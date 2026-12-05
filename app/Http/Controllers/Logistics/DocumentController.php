<?php

namespace App\Http\Controllers\Logistics;

use App\Actions\Logistics\IssueWorkflow;
use App\Actions\Logistics\ProcurementWorkflow;
use App\Actions\Logistics\StockOpnameWorkflow;
use App\Actions\Logistics\StockTransactionWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logistics\LogisticDocumentRequest;
use App\Models\LogisticDocument;
use App\Models\LogisticDocumentLine;
use App\Models\User;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\DocumentPresenter;
use App\Support\Format;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dokumen logistik: daftar, buat, detail, cetak, dan ekspor register.
 * Aksi alur kerja ada di DocumentActionController.
 */
class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user->isHospitalUser(), 403);
        $type = $this->typeFrom($request);

        $records = TableQuery::fromRequest($request, sortable: ['document_date', 'number', 'created_at'], searchable: [], defaultSort: 'created_at', defaultDirection: 'desc')
            ->apply($this->filtered($request, $type)->withCount('lines')->with(['warehouse:id,name', 'targetWarehouse:id,name', 'vendor:id,name', 'workUnit:id,name', 'requester:id,name', 'creator:id,name']));

        return Inertia::render('logistics/documents/index', [
            'records' => $records->through(fn (LogisticDocument $document) => DocumentPresenter::row($document)),
            'type' => $type,
            'tabs' => $this->tabs($user),
            'query' => $request->only(['type', 'search', 'status', 'warehouse_id', 'from', 'to', 'mine', 'sort', 'direction', 'per_page', 'page']),
            'options' => [
                'statuses' => config('logistics.statuses'),
                'warehouses' => DocumentPresenter::options($user)['warehouses'],
            ],
            'can' => [
                'create' => $type ? $this->canCreate($user, $type) : false,
                'emergency' => $type === 'issue_request' && $user->can('logistic-transactions.create'),
                'export' => $type ? $user->can(config('logistics.types')[$type]['view']) : false,
                'view_all' => $type ? $user->can(config('logistics.types')[$type]['view']) : false,
            ],
        ]);
    }

    public function create(Request $request, ProcurementWorkflow $procurement): Response
    {
        $user = $request->user();
        $type = (string) $request->input('type');
        abort_unless(array_key_exists($type, config('logistics.types')), 404);
        $emergency = $type === 'issue_request' && $request->boolean('emergency');
        abort_unless($emergency ? $user->can('logistic-transactions.create') : $this->canCreate($user, $type), 403);

        $parent = null;

        if ($request->filled('parent')) {
            $parent = LogisticDocument::query()->with('lines.item.unit')->findOrFail($request->integer('parent'));
            abort_unless($parent->isVisibleTo($user), 404);
            $remaining = $parent->type === 'purchase_order' ? $procurement->remainingByLine($parent) : [];
            $parent = [
                ...DocumentPresenter::row($parent),
                'vendor_id' => $parent->vendor_id,
                'lines' => $parent->lines->map(fn (LogisticDocumentLine $line) => DocumentPresenter::line($line, $remaining[$line->id]['qty'] ?? null))->values(),
            ];
        }

        return Inertia::render('logistics/documents/form', [
            'type' => $type,
            'typeLabel' => config("logistics.types.{$type}.label"),
            'emergency' => $emergency,
            'document' => null,
            'parent' => $parent,
            'options' => DocumentPresenter::options($user),
            'lots' => DocumentPresenter::lots($request->integer('warehouse_id') ?: null),
        ]);
    }

    public function store(
        LogisticDocumentRequest $request,
        ProcurementWorkflow $procurement,
        IssueWorkflow $issues,
        StockTransactionWorkflow $transactions,
        StockOpnameWorkflow $opnames,
        DocumentBook $book,
    ): RedirectResponse {
        $user = $request->user();
        $type = $request->type();
        $emergency = $request->isEmergency();
        abort_unless($emergency ? $user->can('logistic-transactions.create') : $this->canCreate($user, $type), 403);
        $header = $request->documentData();
        $lines = $request->documentLines();

        $document = DB::transaction(function () use ($type, $emergency, $header, $lines, $user, $request, $procurement, $issues, $transactions, $opnames, $book): LogisticDocument {
            $document = match ($type) {
                'purchase_request' => $procurement->requestPurchase($header, $lines, $user),
                'purchase_order' => $procurement->savePurchaseOrder(null, $header, $lines, $user),
                'goods_receipt' => $procurement->receive($header, $lines, $user),
                'issue_request' => $emergency ? $issues->emergency($header, $lines, $user) : $issues->request($header, $lines, $user),
                'transfer' => $transactions->transfer($header, $lines, $user),
                'vendor_return', 'unit_return' => $transactions->returnStock($type, $header, $lines, $user),
                'writeoff' => $transactions->submitWriteoff($header, $lines, $user),
                'opname' => $opnames->start((int) $header['warehouse_id'], $user, $header['notes'] ?? null, $request->integer('category_id') ?: null),
            };

            if ($request->hasFile('file')) {
                $book->storeFile($document, $request->file('file'), $type === 'goods_receipt' ? 'delivery_note' : 'evidence', $user);
            }

            return $document;
        });

        return to_route('logistics.documents.show', $document)->with('success', "{$document->definition()['short']} {$document->number} disimpan.");
    }

    public function show(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement, StockOpnameWorkflow $opnames): Response
    {
        $user = $request->user();
        abort_unless(! $user->isHospitalUser() && $document->isVisibleTo($user), 404);
        $document->load(['warehouse', 'targetWarehouse', 'vendor', 'workUnit', 'requester', 'creator', 'approver', 'poster', 'receiver', 'canceller', 'parent', 'children',
            'lines.item.unit', 'movements.item.unit', 'movements.warehouse', 'movements.lot', 'movements.user', 'events.user', 'files.user']);
        $remaining = $document->type === 'purchase_order' ? $procurement->remainingByLine($document) : [];
        $abilities = self::abilities($document, $user);

        return Inertia::render('logistics/documents/show', [
            'document' => DocumentPresenter::detail($document),
            'lines' => $document->lines->map(fn (LogisticDocumentLine $line) => [
                ...DocumentPresenter::line($line, $remaining[$line->id]['qty'] ?? null),
                'difference' => $document->type === 'opname' ? $opnames->difference($line) : null,
            ])->values(),
            'movements' => $document->movements->map(fn ($movement) => DocumentPresenter::movement($movement))->values(),
            'events' => $document->events->map(fn ($event) => DocumentPresenter::event($event))->values(),
            'files' => $document->files->map(fn ($file) => DocumentPresenter::file($file))->values(),
            'can' => $abilities,
            'options' => $abilities['prepare'] || $abilities['count']
                ? ['warehouses' => DocumentPresenter::options($user)['warehouses'], 'items' => DocumentPresenter::options($user)['items']]
                : null,
            'lots' => $abilities['prepare'] ? DocumentPresenter::lots($request->integer('warehouse_id') ?: ($document->warehouse_id ?? null)) : [],
            'fileKinds' => config('logistics.file_kinds'),
            'separateInspection' => (bool) config('udd.logistics.separate_inspection', true),
        ]);
    }

    public function edit(Request $request, LogisticDocument $document): Response
    {
        abort_unless($document->type === 'purchase_order' && $document->status === 'draft', 404);
        abort_unless($request->user()->can('purchase-orders.create'), 403);
        $document->load('lines.item.unit', 'parent');

        return Inertia::render('logistics/documents/form', [
            'type' => $document->type,
            'typeLabel' => $document->definition()['label'],
            'emergency' => false,
            'document' => [...DocumentPresenter::detail($document->load('children')), 'lines' => $document->lines->map(fn ($line) => DocumentPresenter::line($line))->values()],
            'parent' => null,
            'options' => DocumentPresenter::options($request->user()),
            'lots' => [],
        ]);
    }

    public function update(LogisticDocumentRequest $request, LogisticDocument $document, ProcurementWorkflow $procurement): RedirectResponse
    {
        abort_unless($document->type === 'purchase_order', 404);
        abort_unless($request->user()->can('purchase-orders.create'), 403);
        $procurement->savePurchaseOrder($document, $request->documentData(), $request->documentLines(), $request->user());

        return to_route('logistics.documents.show', $document)->with('success', 'Draf PO diperbarui.');
    }

    public function print(Request $request, LogisticDocument $document): Response
    {
        $user = $request->user();
        abort_unless(! $user->isHospitalUser() && $document->isVisibleTo($user), 404);
        $document->load(['warehouse', 'targetWarehouse', 'vendor', 'workUnit', 'requester', 'creator', 'approver', 'poster', 'receiver', 'canceller', 'parent', 'children',
            'lines.item.unit', 'movements.item.unit', 'movements.warehouse', 'movements.lot']);

        return Inertia::render('logistics/documents/print', [
            'document' => DocumentPresenter::detail($document),
            'lines' => $document->lines->map(fn ($line) => DocumentPresenter::line($line))->values(),
            'movements' => $document->movements->where('reversal_of_id', null)->map(fn ($movement) => DocumentPresenter::movement($movement))->values(),
            'udd' => [
                'name' => config('udd.name'), 'address' => config('udd.address'), 'city' => config('udd.city'), 'province' => config('udd.province'),
                'phone' => config('udd.phone'), 'email' => config('udd.email'), 'website' => config('udd.website_url'),
                'logo_url' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
                'letterhead_url' => config('udd.letterhead_path') ? asset(config('udd.letterhead_path')) : null,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $type = $this->typeFrom($request);
        abort_unless($type && $request->user()->can(config('logistics.types')[$type]['view']), 403);
        $query = $this->filtered($request, $type)->with(['warehouse:id,name', 'targetWarehouse:id,name', 'vendor:id,name', 'workUnit:id,name', 'requester:id,name', 'creator:id,name'])
            ->withCount('lines')->orderBy('document_date')->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nomor', 'Jenis', 'Tanggal', 'Status', 'Gudang', 'Gudang tujuan', 'Vendor', 'Unit', 'Pemohon/penerima', 'Keperluan', 'Jumlah baris', 'Nilai (Rp)', 'Hasil pemeriksaan', 'Darurat']);

            $query->chunk(500, function ($documents) use ($out): void {
                foreach ($documents as $document) {
                    $row = DocumentPresenter::row($document);
                    fputcsv($out, [
                        $row['number'], $row['type_label'], Format::date($document->document_date), $row['status_label'], $row['warehouse'], $row['target_warehouse'],
                        $row['vendor'], $row['work_unit'], $row['requester'], $row['purpose'], $row['lines_count'], $row['total_amount'], $row['receipt_result_label'], $row['emergency'] ? 'Ya' : '',
                    ]);
                }
            });

            fclose($out);
        }, "register-{$type}-".now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, bool>
     */
    public static function abilities(LogisticDocument $document, User $user): array
    {
        $type = $document->type;
        $status = $document->status;
        $own = $document->created_by === $user->id || $document->requester_id === $user->id;
        $blockedBySelf = $own && ! $user->isSuperAdmin();
        $stockStatuses = ['goods_receipt' => ['posted'], 'issue_request' => ['issued', 'received'], 'transfer' => ['posted'], 'vendor_return' => ['posted'],
            'unit_return' => ['posted'], 'writeoff' => ['posted'], 'opname' => ['posted']];

        $approve = match ($type) {
            'purchase_request' => $status === 'submitted' && $user->can('purchase-requests.approve'),
            'issue_request' => $status === 'submitted' && $user->can('issue-requests.approve'),
            'writeoff' => $status === 'submitted' && $user->can('stock-writeoffs.approve'),
            'opname' => $status === 'submitted' && $user->can('stock-opnames.approve'),
            default => false,
        };
        $reject = match ($type) {
            'purchase_request' => $status === 'submitted' && $user->can('purchase-requests.reject'),
            'issue_request' => in_array($status, ['submitted', 'approved'], true) && $user->can('issue-requests.reject'),
            'writeoff' => $status === 'submitted' && $user->can('stock-writeoffs.reject'),
            'opname' => $status === 'submitted' && $user->can('stock-opnames.reject'),
            default => false,
        };
        $inspect = $type === 'goods_receipt' && $status === 'inspection' && $user->can('goods-receipts.approve');

        return [
            'approve' => $approve && ! $blockedBySelf,
            'reject' => $reject && ! $blockedBySelf,
            'self_blocked' => ($approve || $reject || ($inspect && config('udd.logistics.separate_inspection', true))) && $blockedBySelf,
            'edit' => $type === 'purchase_order' && $status === 'draft' && $user->can('purchase-orders.create'),
            'issue_order' => $type === 'purchase_order' && $status === 'draft' && $user->can('purchase-orders.create'),
            'cancel' => match ($type) {
                'purchase_order' => in_array($status, ['draft', 'issued', 'partial'], true) && $user->can('purchase-orders.void'),
                'issue_request' => in_array($status, ['submitted', 'approved'], true) && ($user->isSuperAdmin() || $document->requester_id === $user->id),
                'opname' => in_array($status, ['counting', 'submitted'], true) && $user->can('stock-opnames.create'),
                default => false,
            },
            'create_order' => $type === 'purchase_request' && in_array($status, ['approved', 'ordered'], true) && $user->can('purchase-orders.create'),
            'create_receipt' => $type === 'purchase_order' && in_array($status, ['issued', 'partial'], true) && $user->can('goods-receipts.create'),
            'inspect' => $inspect && (! config('udd.logistics.separate_inspection', true) || ! $blockedBySelf),
            'prepare' => $type === 'issue_request' && $status === 'approved' && $user->can('logistic-transactions.create'),
            'confirm' => $type === 'issue_request' && $status === 'issued' && ($document->requester_id === $user->id || $user->can('logistic-transactions.create')),
            'confirm_self' => $document->requester_id === $user->id,
            'approve_emergency' => $type === 'issue_request' && $document->emergency && $document->approved_at === null
                && in_array($status, ['issued', 'received'], true) && $user->can('issue-requests.approve') && ! $blockedBySelf,
            'count' => $type === 'opname' && $status === 'counting' && $user->can('stock-opnames.create'),
            'reverse' => in_array($status, $stockStatuses[$type] ?? [], true) && $user->can('logistic-transactions.void'),
            'upload' => ! in_array($status, ['cancelled', 'reversed'], true) && ($own || $user->can(config("logistics.types.{$type}.create") ?? 'logistic-transactions.create') || $user->can('logistic-transactions.create')),
        ];
    }

    public static function canCreate(User $user, string $type): bool
    {
        $permission = config("logistics.types.{$type}.create");

        return $permission === null ? ! $user->isHospitalUser() : $user->can($permission);
    }

    /**
     * @return list<array{key: string, label: string, pending: int}>
     */
    protected function tabs(User $user): array
    {
        return collect(config('logistics.types'))
            ->filter(fn (array $definition, string $key) => $user->can($definition['view']) || self::canCreate($user, $key))
            ->map(fn (array $definition, string $key) => [
                'key' => $key,
                'label' => $definition['short'],
                'pending' => $user->can($definition['view']) ? LogisticDocument::query()->where('type', $key)->whereIn('status', match ($key) {
                    'purchase_request', 'issue_request', 'writeoff' => ['submitted'],
                    'goods_receipt' => ['inspection'],
                    'opname' => ['counting', 'submitted'],
                    'purchase_order' => ['draft'],
                    default => ['-'],
                })->count() : 0,
            ])->values()->all();
    }

    protected function typeFrom(Request $request): ?string
    {
        $type = (string) $request->input('type');

        if (array_key_exists($type, config('logistics.types'))) {
            return $type;
        }

        return collect($this->tabs($request->user()))->pluck('key')->first();
    }

    /**
     * @return Builder<LogisticDocument>
     */
    protected function filtered(Request $request, ?string $type): Builder
    {
        $user = $request->user();

        return LogisticDocument::query()
            ->visibleTo($user, $type ?? '-')
            ->when($request->boolean('mine'), fn (Builder $q) => $q->where(fn (Builder $own) => $own->where('requester_id', $user->id)->orWhere('created_by', $user->id)))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')))
            ->when($request->filled('warehouse_id'), fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('warehouse_id', $request->integer('warehouse_id'))->orWhere('target_warehouse_id', $request->integer('warehouse_id'))))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('document_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('document_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%';
                $q->where(fn (Builder $s) => $s->where('number', 'like', $term)->orWhere('purpose', 'like', $term)->orWhere('reference_number', 'like', $term)
                    ->orWhereHas('lines.item', fn (Builder $i) => $i->where('name', 'like', $term)->orWhere('code', 'like', $term)));
            });
    }
}
