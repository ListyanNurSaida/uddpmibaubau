<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceInvoice;
use App\Models\FinanceTransaction;
use App\Models\LogisticDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ringkasan keuangan UDD PMI: saldo kas/bank, arus kas masuk/keluar, piutang BPPD RS,
 * dan referensi pengadaan logistik yang disetujui/diterima.
 */
class FinanceDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('finance.view');

        $from = (string) $request->input('from', now()->startOfMonth()->toDateString());
        $to = (string) $request->input('to', now()->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $accounts = FinanceAccount::query()->orderByDesc('is_active')->orderBy('code')->get();
        $totalBalance = (int) $accounts->where('is_active', true)->sum('current_balance');

        $postedQuery = FinanceTransaction::query()
            ->where('status', 'posted')
            ->whereBetween('transaction_date', [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()]);

        $incomeTotal = (int) (clone $postedQuery)->where('type', 'income')->sum('amount');
        $expenseTotal = (int) (clone $postedQuery)->where('type', 'expense')->sum('amount');

        $pendingApprovalCount = FinanceTransaction::query()->where('status', 'pending_approval')->count();

        $receivables = FinanceInvoice::query()
            ->whereIn('status', ['issued', 'partially_paid'])
            ->with('hospital:id,name')
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn (FinanceInvoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'hospital' => $inv->hospital->name,
                'due_date' => $inv->due_date?->toDateString(),
                'subtotal' => $inv->subtotal,
                'paid_amount' => $inv->paid_amount,
                'remaining' => $inv->remainingAmount(),
                'status' => $inv->status,
                'status_label' => config("finance.invoice_statuses.{$inv->status}", $inv->status),
            ]);

        $totalReceivables = (int) FinanceInvoice::query()
            ->whereIn('status', ['issued', 'partially_paid'])
            ->selectRaw('COALESCE(SUM(subtotal - paid_amount), 0) as total')
            ->value('total');

        $recentTransactions = FinanceTransaction::query()
            ->with(['account:id,code,name'])
            ->latest('transaction_date')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (FinanceTransaction $trx) => [
                'id' => $trx->id,
                'transaction_number' => $trx->transaction_number,
                'transaction_date' => $trx->transaction_date->toDateString(),
                'account' => $trx->account->code.' — '.$trx->account->name,
                'type' => $trx->type,
                'type_label' => config("finance.transaction_types.{$trx->type}", $trx->type),
                'category_label' => config("finance.transaction_categories.{$trx->category}", $trx->category),
                'amount' => $trx->amount,
                'description' => $trx->description,
                'status' => $trx->status,
                'status_label' => config("finance.transaction_statuses.{$trx->status}", $trx->status),
            ]);

        $procurements = LogisticDocument::query()
            ->whereIn('type', ['purchase_order', 'goods_receipt'])
            ->whereIn('status', ['approved', 'posted', 'received'])
            ->with('vendor:id,name')
            ->latest('document_date')
            ->limit(6)
            ->get(['id', 'number', 'type', 'document_date', 'vendor_id', 'total_amount', 'status'])
            ->map(fn (LogisticDocument $doc) => [
                'id' => $doc->id,
                'number' => $doc->number,
                'type_label' => $doc->type === 'purchase_order' ? 'PO Logistik' : 'Penerimaan Barang',
                'document_date' => $doc->document_date?->toDateString(),
                'vendor' => $doc->vendor?->name ?? '—',
                'total_amount' => (int) round((float) $doc->total_amount),
                'status' => $doc->status,
            ]);

        return Inertia::render('finance/dashboard', [
            'filters' => ['from' => $from, 'to' => $to],
            'summary' => [
                'total_balance' => $totalBalance,
                'income' => $incomeTotal,
                'expense' => $expenseTotal,
                'net_cashflow' => $incomeTotal - $expenseTotal,
                'receivables' => $totalReceivables,
                'pending_approvals' => $pendingApprovalCount,
            ],
            'accounts' => $accounts->map(fn (FinanceAccount $acc) => [
                'id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type_label' => config("finance.account_types.{$acc->type}", $acc->type),
                'current_balance' => $acc->current_balance,
                'is_active' => $acc->is_active,
            ]),
            'receivables' => $receivables,
            'recentTransactions' => $recentTransactions,
            'procurements' => $procurements,
        ]);
    }
}
