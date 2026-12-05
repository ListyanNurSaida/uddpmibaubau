<?php

namespace App\Services\Finance;

use App\Models\BloodDispatch;
use App\Models\FinanceInvoice;
use App\Models\FinancePayment;
use App\Models\FinanceTariff;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan tagihan BPPD rumah sakit (dari serah terima darah atau manual)
 * beserta penerimaan pembayarannya yang otomatis memposting kas masuk.
 */
class FinanceInvoiceService
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected FinanceLedgerService $ledger,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): FinanceInvoice
    {
        return DB::transaction(function () use ($data, $actor): FinanceInvoice {
            $dispatchId = ! empty($data['blood_dispatch_id']) ? (int) $data['blood_dispatch_id'] : null;
            $hospitalId = (int) $data['hospital_id'];

            if ($dispatchId !== null) {
                $exists = FinanceInvoice::query()
                    ->where('blood_dispatch_id', $dispatchId)
                    ->where('status', '!=', 'void')
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages(['blood_dispatch_id' => 'Dokumen serah terima ini sudah memiliki tagihan aktif.']);
                }
            }

            $items = (array) ($data['items'] ?? []);
            if ($items === [] && $dispatchId !== null) {
                $items = $this->itemsFromDispatch($dispatchId);
            }

            if ($items === []) {
                throw ValidationException::withMessages(['items' => 'Minimal harus terdapat 1 rincian tagihan BPPD.']);
            }

            $subtotal = 0;
            $normalizedItems = [];
            foreach ($items as $item) {
                $qty = max(1, (int) $item['quantity']);
                $price = max(0, (int) $item['unit_price']);
                $lineTotal = $qty * $price;
                $subtotal += $lineTotal;
                $normalizedItems[] = [
                    'component_type_id' => ! empty($item['component_type_id']) ? (int) $item['component_type_id'] : null,
                    'description' => (string) $item['description'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'total_price' => $lineTotal,
                ];
            }

            $number = $this->numbers->next(
                'finance.numbering.invoice',
                now(),
                fn (string $candidate) => FinanceInvoice::query()->where('invoice_number', $candidate)->exists(),
            );

            $invoice = FinanceInvoice::query()->create([
                'invoice_number' => $number,
                'hospital_id' => $hospitalId,
                'blood_dispatch_id' => $dispatchId,
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? now()->addDays(30)->toDateString(),
                'subtotal' => $subtotal,
                'paid_amount' => 0,
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($normalizedItems as $line) {
                $invoice->items()->create($line);
            }

            $this->auditLogger->log('finance.invoice_created', $invoice, newValues: [
                'invoice_number' => $number,
                'hospital_id' => $hospitalId,
                'subtotal' => $subtotal,
            ]);

            return $invoice->fresh(['items', 'hospital']);
        });
    }

    public function issue(FinanceInvoice $invoice, User $actor): FinanceInvoice
    {
        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Hanya draf tagihan yang dapat diterbitkan.']);
        }

        $invoice->forceFill([
            'status' => 'issued',
            'issued_by' => $actor->id,
            'issued_at' => now(),
        ])->save();

        $this->auditLogger->log('finance.invoice_issued', $invoice, oldValues: ['status' => 'draft'], newValues: ['status' => 'issued']);

        return $invoice->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(FinanceInvoice $invoice, array $data, User $actor): FinancePayment
    {
        return DB::transaction(function () use ($invoice, $data, $actor): FinancePayment {
            $locked = FinanceInvoice::query()->with('hospital:id,name')->lockForUpdate()->findOrFail($invoice->id);
            if (! in_array($locked->status, ['issued', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['status' => 'Pembayaran hanya dapat dicatat pada tagihan berstatus Diterbitkan atau Dibayar Sebagian.']);
            }

            $amount = (int) $data['amount'];
            $remaining = $locked->remainingAmount();
            if ($amount <= 0 || $amount > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus antara Rp 1 hingga sisa tagihan (Rp '.number_format($remaining, 0, ',', '.').').']);
            }

            $trx = $this->ledger->recordTransaction([
                'finance_account_id' => (int) $data['finance_account_id'],
                'type' => 'income',
                'category' => 'bppd',
                'transaction_date' => $data['payment_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'description' => "Pembayaran {$locked->invoice_number} ({$locked->hospital->name})",
                'reference_type' => 'invoice',
                'reference_id' => $locked->id,
                'reference_number' => $locked->invoice_number,
                'counterparty' => $locked->hospital->name,
            ], $actor, autoApprove: true);

            $payNumber = $this->numbers->next(
                'finance.numbering.payment',
                now(),
                fn (string $candidate) => FinancePayment::query()->where('payment_number', $candidate)->exists(),
            );

            $payment = FinancePayment::query()->create([
                'payment_number' => $payNumber,
                'finance_invoice_id' => $locked->id,
                'finance_account_id' => (int) $data['finance_account_id'],
                'finance_transaction_id' => $trx->id,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'method' => (string) ($data['method'] ?? 'transfer'),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            $newPaid = $locked->paid_amount + $amount;
            $newStatus = $newPaid >= $locked->subtotal ? 'paid' : 'partially_paid';

            $locked->forceFill([
                'paid_amount' => $newPaid,
                'status' => $newStatus,
            ])->save();

            $this->auditLogger->log('finance.payment_recorded', $locked, oldValues: ['paid_amount' => $locked->paid_amount - $amount], newValues: [
                'payment_number' => $payNumber,
                'amount' => $amount,
                'status' => $newStatus,
            ]);

            return $payment;
        });
    }

    public function void(FinanceInvoice $invoice, User $actor, string $reason): FinanceInvoice
    {
        if ($invoice->paid_amount > 0) {
            throw ValidationException::withMessages(['status' => 'Tagihan yang sudah menerima pembayaran tidak dapat dibatalkan.']);
        }
        if ($invoice->status === 'void') {
            return $invoice;
        }

        $old = $invoice->status;
        $invoice->forceFill([
            'status' => 'void',
            'void_reason' => $reason,
            'voided_by' => $actor->id,
            'voided_at' => now(),
        ])->save();

        $this->auditLogger->log('finance.invoice_voided', $invoice, oldValues: ['status' => $old], newValues: ['status' => 'void'], reason: $reason);

        return $invoice->fresh();
    }

    /**
     * @return list<array{component_type_id: int, description: string, quantity: int, unit_price: int}>
     */
    private function itemsFromDispatch(int $dispatchId): array
    {
        $dispatch = BloodDispatch::query()->with('allocations.component.componentType:id,code,name')->findOrFail($dispatchId);
        $tariffs = FinanceTariff::query()
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->unique('component_type_id')
            ->keyBy('component_type_id');

        return $dispatch->allocations
            ->groupBy(fn ($allocation) => $allocation->component->component_type_id)
            ->map(function (Collection $group, int|string $typeId) use ($tariffs): array {
                $type = $group->first()->component->componentType;
                $tariff = $tariffs->get((int) $typeId);
                if ($tariff === null) {
                    throw ValidationException::withMessages([
                        'blood_dispatch_id' => "Tarif BPPD aktif untuk komponen {$type->code} belum ditetapkan.",
                    ]);
                }

                return [
                    'component_type_id' => (int) $typeId,
                    'description' => "Penggantian BPPD {$type->code} — {$type->name}",
                    'quantity' => $group->count(),
                    'unit_price' => (int) $tariff->amount,
                ];
            })
            ->values()
            ->all();
    }
}
