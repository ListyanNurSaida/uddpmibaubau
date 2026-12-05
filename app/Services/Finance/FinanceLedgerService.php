<?php

namespace App\Services\Finance;

use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan buku kas & mutasi keuangan dengan persetujuan four-eyes pada pengeluaran
 * serta koreksi reversal tanpa menghapus transaksi yang sudah terposting.
 */
class FinanceLedgerService
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordTransaction(array $data, User $actor, bool $autoApprove = false): FinanceTransaction
    {
        return DB::transaction(function () use ($data, $actor, $autoApprove): FinanceTransaction {
            $account = FinanceAccount::query()->lockForUpdate()->findOrFail((int) $data['finance_account_id']);
            if (! $account->is_active) {
                throw ValidationException::withMessages(['finance_account_id' => 'Akun kas/bank sedang nonaktif.']);
            }

            $type = (string) $data['type'];
            $amount = (int) $data['amount'];
            $shouldPostNow = $type === 'income' || $autoApprove;

            if ($shouldPostNow && $type === 'expense' && $account->current_balance < $amount) {
                throw ValidationException::withMessages(['amount' => 'Saldo akun tidak mencukupi untuk pengeluaran ini.']);
            }

            $number = $this->numbers->next(
                'finance.numbering.transaction',
                now(),
                fn (string $candidate) => FinanceTransaction::query()->where('transaction_number', $candidate)->exists(),
            );

            $status = $shouldPostNow ? 'posted' : 'pending_approval';
            $trx = FinanceTransaction::query()->create([
                'transaction_number' => $number,
                'finance_account_id' => $account->id,
                'type' => $type,
                'category' => (string) $data['category'],
                'transaction_date' => $data['transaction_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'description' => (string) $data['description'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'counterparty' => $data['counterparty'] ?? null,
                'evidence_path' => $data['evidence_path'] ?? null,
                'status' => $status,
                'created_by' => $actor->id,
                'approved_by' => $shouldPostNow ? $actor->id : null,
                'approved_at' => $shouldPostNow ? now() : null,
            ]);

            if ($shouldPostNow) {
                $delta = $type === 'income' ? $amount : -$amount;
                $account->forceFill(['current_balance' => $account->current_balance + $delta])->save();
            }

            $this->auditLogger->log('finance.transaction_created', $trx, newValues: [
                'transaction_number' => $number,
                'type' => $type,
                'amount' => $amount,
                'status' => $status,
            ]);

            return $trx;
        });
    }

    public function approve(FinanceTransaction $trx, User $actor): FinanceTransaction
    {
        if (! $actor->isSuperAdmin() && $trx->created_by === $actor->id) {
            throw ValidationException::withMessages(['transaction' => 'Persetujuan pengeluaran harus dilakukan oleh petugas berbeda (four-eyes).']);
        }

        return DB::transaction(function () use ($trx, $actor): FinanceTransaction {
            $locked = FinanceTransaction::query()->lockForUpdate()->findOrFail($trx->id);
            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Transaksi tidak berada dalam status menunggu persetujuan.']);
            }

            $account = FinanceAccount::query()->lockForUpdate()->findOrFail($locked->finance_account_id);
            if ($locked->type === 'expense' && $account->current_balance < $locked->amount) {
                throw ValidationException::withMessages(['amount' => 'Saldo akun kas/bank tidak mencukupi untuk menyetujui pengeluaran ini.']);
            }

            $delta = $locked->type === 'income' ? $locked->amount : -$locked->amount;
            $account->forceFill(['current_balance' => $account->current_balance + $delta])->save();

            $locked->forceFill([
                'status' => 'posted',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            $this->auditLogger->log('finance.transaction_approved', $locked, oldValues: ['status' => 'pending_approval'], newValues: [
                'status' => 'posted',
                'account_balance' => $account->current_balance,
            ]);

            return $locked->fresh();
        });
    }

    public function reject(FinanceTransaction $trx, User $actor, string $reason): FinanceTransaction
    {
        if ($trx->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => 'Hanya transaksi menunggu persetujuan yang dapat ditolak.']);
        }

        $trx->forceFill([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ])->save();

        $this->auditLogger->log('finance.transaction_rejected', $trx, oldValues: ['status' => 'pending_approval'], newValues: ['status' => 'rejected'], reason: $reason);

        return $trx->fresh();
    }

    public function reverse(FinanceTransaction $trx, User $actor, string $reason): FinanceTransaction
    {
        return DB::transaction(function () use ($trx, $actor, $reason): FinanceTransaction {
            $locked = FinanceTransaction::query()->lockForUpdate()->findOrFail($trx->id);
            if ($locked->status !== 'posted') {
                throw ValidationException::withMessages(['status' => 'Hanya transaksi terposting yang dapat dibatalkan melalui reversal.']);
            }

            $account = FinanceAccount::query()->lockForUpdate()->findOrFail($locked->finance_account_id);
            $offsetType = $locked->type === 'income' ? 'expense' : 'income';
            $delta = $offsetType === 'income' ? $locked->amount : -$locked->amount;

            if ($account->current_balance + $delta < 0) {
                throw ValidationException::withMessages(['amount' => 'Saldo akun tidak mencukupi untuk membalikkan pemasukan ini.']);
            }

            $account->forceFill(['current_balance' => $account->current_balance + $delta])->save();

            $number = $this->numbers->next(
                'finance.numbering.transaction',
                now(),
                fn (string $candidate) => FinanceTransaction::query()->where('transaction_number', $candidate)->exists(),
            );

            $reversal = FinanceTransaction::query()->create([
                'transaction_number' => $number,
                'finance_account_id' => $account->id,
                'type' => $offsetType,
                'category' => $locked->category,
                'transaction_date' => now()->toDateString(),
                'amount' => $locked->amount,
                'description' => "Reversal {$locked->transaction_number}: {$reason}",
                'reference_type' => 'reversal',
                'reference_id' => $locked->id,
                'reference_number' => $locked->transaction_number,
                'counterparty' => $locked->counterparty,
                'status' => 'posted',
                'reversed_from_id' => $locked->id,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            $locked->forceFill([
                'status' => 'reversed',
                'reversal_reason' => $reason,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
            ])->save();

            $this->auditLogger->log('finance.transaction_reversed', $locked, oldValues: ['status' => 'posted'], newValues: [
                'status' => 'reversed',
                'reversal_number' => $number,
            ], reason: $reason);

            return $reversal;
        });
    }
}
