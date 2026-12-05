<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BloodDispatch;
use App\Models\FinanceAccount;
use App\Models\FinanceInvoice;
use App\Models\FinancePayment;
use App\Models\FinanceTariff;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\FinanceInvoiceService;
use App\Services\Reporting\TabularExporter;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengelolaan tagihan BPPD rumah sakit dari pengiriman darah atau manual beserta pembayarannya.
 */
class FinanceInvoiceController extends Controller
{
    public function __construct(
        protected FinanceInvoiceService $invoices,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('finance-invoices.view');

        $table = TableQuery::fromRequest(
            request: $request,
            sortable: ['invoice_number', 'invoice_date', 'due_date', 'subtotal', 'paid_amount', 'status'],
            searchable: ['invoice_number', 'notes'],
            defaultSort: 'invoice_date',
            defaultDirection: 'desc',
        );

        $status = $request->string('status')->toString();
        $hospitalId = $request->integer('hospital_id');

        $query = FinanceInvoice::query()
            ->with(['hospital:id,name', 'dispatch:id,dispatch_number'])
            ->when(array_key_exists($status, config('finance.invoice_statuses', [])), fn ($q) => $q->where('status', $status))
            ->when($hospitalId > 0, fn ($q) => $q->where('hospital_id', $hospitalId));

        $records = $table->apply($query)->through(fn (FinanceInvoice $inv) => [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'hospital' => $inv->hospital->name,
            'dispatch_number' => $inv->dispatch?->dispatch_number,
            'invoice_date' => $inv->invoice_date->toDateString(),
            'due_date' => $inv->due_date?->toDateString(),
            'subtotal' => $inv->subtotal,
            'paid_amount' => $inv->paid_amount,
            'remaining' => $inv->remainingAmount(),
            'status' => $inv->status,
            'status_label' => config("finance.invoice_statuses.{$inv->status}", $inv->status),
        ]);

        // Daftar serah terima darah RS yang belum memiliki tagihan aktif
        $billedDispatchIds = FinanceInvoice::query()->whereNotNull('blood_dispatch_id')->where('status', '!=', 'void')->pluck('blood_dispatch_id');
        $unbilledDispatches = BloodDispatch::query()
            ->with('hospital:id,name')
            ->whereNotIn('id', $billedDispatchIds)
            ->latest('dispatched_at')
            ->limit(30)
            ->get(['id', 'dispatch_number', 'hospital_id', 'dispatched_at'])
            ->map(fn (BloodDispatch $d) => [
                'id' => $d->id,
                'hospital_id' => $d->hospital_id,
                'label' => "{$d->dispatch_number} — {$d->hospital?->name} ({$d->dispatched_at?->format('d/m/Y')})",
            ]);

        $user = $request->user();

        return Inertia::render('finance/invoices', [
            'records' => $records,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => [
                'status' => $status,
                'hospital_id' => $hospitalId > 0 ? (string) $hospitalId : '',
                'search' => $table->search ?? '',
            ],
            'options' => [
                'hospitals' => Hospital::query()->orderBy('name')->get(['id', 'name']),
                'components' => ReferenceItem::query()->where('type', 'blood-components')->orderBy('code')->get(['id', 'code', 'name']),
                'tariffs' => FinanceTariff::query()->where('is_active', true)->pluck('amount', 'component_type_id'),
                'unbilled_dispatches' => $unbilledDispatches,
                'statuses' => collect(config('finance.invoice_statuses', []))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'can' => [
                'create' => $user->can('finance-invoices.create'),
                'export' => $user->can('finance-invoices.export'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('finance-invoices.create');
        $validated = $request->validate([
            'hospital_id' => ['required', Rule::exists('hospitals', 'id')],
            'blood_dispatch_id' => ['nullable', Rule::exists('blood_dispatches', 'id')],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['nullable', 'array'],
            'items.*.component_type_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'blood-components')],
            'items.*.description' => ['required_with:items', 'string', 'max:200'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.unit_price' => ['required_with:items', 'integer', 'min:0'],
        ]);

        $invoice = $this->invoices->create($validated, $request->user());

        return to_route('finance.invoices.show', $invoice)->with('success', "Tagihan {$invoice->invoice_number} dibuat.");
    }

    public function show(Request $request, FinanceInvoice $invoice): Response
    {
        Gate::authorize('finance-invoices.view');
        $invoice->load(['hospital', 'dispatch', 'items.componentType:id,code,name', 'payments.account:id,code,name', 'payments.recorder:id,name', 'creator:id,name']);
        $user = $request->user();

        return Inertia::render('finance/invoice-show', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'hospital' => $invoice->hospital->name,
                'dispatch_number' => $invoice->dispatch?->dispatch_number,
                'invoice_date' => $invoice->invoice_date->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'subtotal' => $invoice->subtotal,
                'paid_amount' => $invoice->paid_amount,
                'remaining' => $invoice->remainingAmount(),
                'status' => $invoice->status,
                'status_label' => config("finance.invoice_statuses.{$invoice->status}", $invoice->status),
                'notes' => $invoice->notes,
                'void_reason' => $invoice->void_reason,
                'creator' => $invoice->creator?->name,
                'items' => $invoice->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'total_price' => $item->total_price,
                ]),
                'payments' => $invoice->payments->map(fn (FinancePayment $pay) => [
                    'id' => $pay->id,
                    'payment_number' => $pay->payment_number,
                    'payment_date' => $pay->payment_date->toDateString(),
                    'account' => $pay->account->code.' — '.$pay->account->name,
                    'amount' => $pay->amount,
                    'method_label' => config("finance.payment_methods.{$pay->method}", $pay->method),
                    'reference' => $pay->reference,
                    'recorder' => $pay->recorder?->name,
                ]),
            ],
            'options' => [
                'accounts' => FinanceAccount::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
                'methods' => collect(config('finance.payment_methods', []))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'can' => [
                'issue' => $invoice->status === 'draft' && $user->can('finance-invoices.issue'),
                'pay' => in_array($invoice->status, ['issued', 'partially_paid'], true) && $user->can('finance-invoices.pay'),
                'void' => $invoice->paid_amount === 0 && $invoice->status !== 'void' && $user->can('finance-invoices.void'),
                'print' => $user->can('finance-invoices.print'),
            ],
        ]);
    }

    public function issue(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        Gate::authorize('finance-invoices.issue');
        $this->invoices->issue($invoice, $request->user());

        return back()->with('success', "Tagihan {$invoice->invoice_number} diterbitkan.");
    }

    public function pay(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        Gate::authorize('finance-invoices.pay');
        $validated = $request->validate([
            'finance_account_id' => ['required', Rule::exists('finance_accounts', 'id')],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(array_keys((array) config('finance.payment_methods')))],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->invoices->recordPayment($invoice, $validated, $request->user());

        return back()->with('success', "Pembayaran {$payment->payment_number} dicatat dan otomatis diposting ke kas.");
    }

    public function void(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        Gate::authorize('finance-invoices.void');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan pembatalan']);
        $this->invoices->void($invoice, $request->user(), $validated['reason']);

        return back()->with('success', "Tagihan {$invoice->invoice_number} dibatalkan.");
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('finance-invoices.export');
        $format = $exporter->resolveFormat($request, 'csv');
        $status = $request->string('status')->toString();

        $rows = FinanceInvoice::query()
            ->with('hospital:id,name')
            ->when(array_key_exists($status, config('finance.invoice_statuses', [])), fn ($q) => $q->where('status', $status))
            ->orderByDesc('invoice_date')
            ->get()
            ->map(fn (FinanceInvoice $inv) => [
                $inv->invoice_number,
                $inv->hospital->name,
                $inv->invoice_date->format('d/m/Y'),
                $inv->due_date?->format('d/m/Y') ?? '—',
                $inv->subtotal,
                $inv->paid_amount,
                $inv->remainingAmount(),
                config("finance.invoice_statuses.{$inv->status}", $inv->status),
            ])
            ->all();

        $this->auditLogger->log('finance.invoices_exported', metadata: ['format' => $format, 'rows' => count($rows)]);

        return $exporter->stream(
            format: $format,
            filenameBase: 'tagihan-bppd-rumah-sakit',
            title: 'Daftar Tagihan BPPD Rumah Sakit',
            headers: ['No. Tagihan', 'Rumah Sakit', 'Tanggal', 'Jatuh Tempo', 'Total (Rp)', 'Dibayar (Rp)', 'Sisa (Rp)', 'Status'],
            rows: $rows,
        );
    }
}
