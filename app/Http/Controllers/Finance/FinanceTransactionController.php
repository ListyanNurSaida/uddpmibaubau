<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\FinanceLedgerService;
use App\Services\Reporting\TabularExporter;
use App\Services\Security\UploadedFileScanner;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daftar & pencatatan mutasi kas/bank, persetujuan pengeluaran, bukti dokumen privat,
 * reversal transaksi terposting, serta ekspor XLSX/PDF/CSV.
 */
class FinanceTransactionController extends Controller
{
    public function __construct(
        protected FinanceLedgerService $ledger,
        protected UploadedFileScanner $scanner,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('finance-transactions.view');
        $filters = $this->filters($request);

        $table = TableQuery::fromRequest(
            request: $request,
            sortable: ['transaction_number', 'transaction_date', 'type', 'amount', 'status', 'created_at'],
            searchable: ['transaction_number', 'description', 'counterparty', 'reference_number'],
            defaultSort: 'transaction_date',
            defaultDirection: 'desc',
        );

        $user = $request->user();
        $records = $table->apply($this->filtered($filters))->through(fn (FinanceTransaction $trx) => [
            'id' => $trx->id,
            'transaction_number' => $trx->transaction_number,
            'transaction_date' => $trx->transaction_date->toDateString(),
            'account' => $trx->account->code.' — '.$trx->account->name,
            'type' => $trx->type,
            'type_label' => config("finance.transaction_types.{$trx->type}", $trx->type),
            'category' => $trx->category,
            'category_label' => config("finance.transaction_categories.{$trx->category}", $trx->category),
            'amount' => $trx->amount,
            'description' => $trx->description,
            'counterparty' => $trx->counterparty,
            'reference_number' => $trx->reference_number,
            'has_evidence' => $trx->evidence_path !== null,
            'status' => $trx->status,
            'status_label' => config("finance.transaction_statuses.{$trx->status}", $trx->status),
            'creator' => $trx->creator?->name,
            'approver' => $trx->approver?->name,
            'can_approve' => $trx->status === 'pending_approval' && $user->can('finance-transactions.approve') && ($user->isSuperAdmin() || $trx->created_by !== $user->id),
            'can_reject' => $trx->status === 'pending_approval' && $user->can('finance-transactions.reject'),
            'can_reverse' => $trx->status === 'posted' && $user->can('finance-transactions.reverse'),
        ]);

        return Inertia::render('finance/transactions', [
            'records' => $records,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => $filters,
            'options' => [
                'accounts' => FinanceAccount::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'current_balance']),
                'types' => collect(config('finance.transaction_types', []))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'categories' => collect(config('finance.transaction_categories', []))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'statuses' => collect(config('finance.transaction_statuses', []))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'can' => [
                'create' => $user->can('finance-transactions.create'),
                'export' => $user->can('finance-transactions.export'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('finance-transactions.create');
        $validated = $request->validate([
            'finance_account_id' => ['required', Rule::exists('finance_accounts', 'id')],
            'type' => ['required', Rule::in(['income', 'expense'])],
            'category' => ['required', Rule::in(array_keys((array) config('finance.transaction_categories')))],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:255'],
            'counterparty' => ['nullable', 'string', 'max:150'],
            'reference_number' => ['nullable', 'string', 'max:60'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ]);

        $evidencePath = null;
        if ($request->hasFile('evidence')) {
            $file = $request->file('evidence');
            $this->scanner->assertSafe($file, ['pdf', 'jpg', 'jpeg', 'png'], 4096);
            $evidencePath = $file->store('finance-evidence', 'local');
        }

        $trx = $this->ledger->recordTransaction([
            ...$validated,
            'evidence_path' => $evidencePath,
        ], $request->user());

        $msg = $trx->status === 'posted'
            ? "Transaksi {$trx->transaction_number} dicatat dan diposting ke saldo kas."
            : "Pengeluaran {$trx->transaction_number} dicatat (menunggu persetujuan pejabat berwenang).";

        return back()->with('success', $msg);
    }

    public function approve(Request $request, FinanceTransaction $transaction): RedirectResponse
    {
        Gate::authorize('finance-transactions.approve');
        $this->ledger->approve($transaction, $request->user());

        return back()->with('success', "Transaksi {$transaction->transaction_number} disetujui dan saldo akun diperbarui.");
    }

    public function reject(Request $request, FinanceTransaction $transaction): RedirectResponse
    {
        Gate::authorize('finance-transactions.reject');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan penolakan']);
        $this->ledger->reject($transaction, $request->user(), $validated['reason']);

        return back()->with('success', "Transaksi {$transaction->transaction_number} ditolak.");
    }

    public function reverse(Request $request, FinanceTransaction $transaction): RedirectResponse
    {
        Gate::authorize('finance-transactions.reverse');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan reversal']);
        $this->ledger->reverse($transaction, $request->user(), $validated['reason']);

        return back()->with('success', "Transaksi {$transaction->transaction_number} dibatalkan dengan jurnal reversal.");
    }

    public function evidence(FinanceTransaction $transaction): StreamedResponse
    {
        Gate::authorize('finance-transactions.view');
        abort_unless($transaction->evidence_path && Storage::disk('local')->exists($transaction->evidence_path), 404);

        return Storage::disk('local')->response($transaction->evidence_path, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('finance-transactions.export');
        $filters = $this->filters($request);
        $format = $exporter->resolveFormat($request, 'csv');

        $rows = $this->filtered($filters)
            ->orderByDesc('transaction_date')
            ->get()
            ->map(fn (FinanceTransaction $trx) => [
                $trx->transaction_number,
                $trx->transaction_date->format('d/m/Y'),
                $trx->account->code.' — '.$trx->account->name,
                config("finance.transaction_types.{$trx->type}", $trx->type),
                config("finance.transaction_categories.{$trx->category}", $trx->category),
                $trx->amount,
                $trx->description,
                $trx->counterparty ?? '—',
                config("finance.transaction_statuses.{$trx->status}", $trx->status),
            ])
            ->all();

        $this->auditLogger->log('finance.transactions_exported', metadata: ['format' => $format, 'rows' => count($rows), 'filters' => $filters]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'mutasi-keuangan-udd',
            title: 'Daftar Mutasi Kas & Keuangan',
            headers: ['No. Transaksi', 'Tanggal', 'Akun Kas/Bank', 'Jenis', 'Kategori', 'Nominal (Rp)', 'Uraian', 'Pihak Terkait', 'Status'],
            rows: $rows,
        );
    }

    /**
     * @return array{from: string, to: string, finance_account_id: string, type: string, category: string, status: string, search: string}
     */
    private function filters(Request $request): array
    {
        return [
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'finance_account_id' => (string) $request->input('finance_account_id', ''),
            'type' => (string) $request->input('type', ''),
            'category' => (string) $request->input('category', ''),
            'status' => (string) $request->input('status', ''),
            'search' => trim((string) $request->input('search', '')),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<FinanceTransaction>
     */
    private function filtered(array $filters): Builder
    {
        return FinanceTransaction::query()
            ->with(['account:id,code,name', 'creator:id,name', 'approver:id,name'])
            ->when($filters['from'] !== '', fn ($q) => $q->where('transaction_date', '>=', Carbon::parse($filters['from'])->toDateString()))
            ->when($filters['to'] !== '', fn ($q) => $q->where('transaction_date', '<=', Carbon::parse($filters['to'])->toDateString()))
            ->when($filters['finance_account_id'] !== '', fn ($q) => $q->where('finance_account_id', (int) $filters['finance_account_id']))
            ->when(in_array($filters['type'], ['income', 'expense'], true), fn ($q) => $q->where('type', $filters['type']))
            ->when(array_key_exists($filters['category'], config('finance.transaction_categories', [])), fn ($q) => $q->where('category', $filters['category']))
            ->when(array_key_exists($filters['status'], config('finance.transaction_statuses', [])), fn ($q) => $q->where('status', $filters['status']));
    }
}
