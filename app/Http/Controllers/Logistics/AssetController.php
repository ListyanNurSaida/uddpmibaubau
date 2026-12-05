<?php

namespace App\Http\Controllers\Logistics;

use App\Actions\Logistics\ManageAsset;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WorkUnit;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\DocumentPresenter;
use App\Support\Format;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Register aset, pemeliharaan/servis/kalibrasi, peminjaman, dan penghapusan.
 */
class AssetController extends Controller
{
    public function __construct(protected ManageAsset $assets) {}

    public function index(Request $request): Response
    {
        Gate::authorize('assets.view');
        $records = TableQuery::fromRequest($request, sortable: ['code', 'name', 'next_maintenance_at', 'acquired_at'], searchable: [], defaultSort: 'code', defaultDirection: 'asc')
            ->apply($this->filtered($request)->with(['category:id,name', 'warehouse:id,name', 'workUnit:id,name', 'responsible:id,name']));

        return Inertia::render('logistics/assets/index', [
            'records' => $records->through(fn (Asset $asset) => $this->row($asset)),
            'query' => $request->only(['search', 'status', 'category_id', 'due', 'sort', 'direction', 'per_page', 'page']),
            'options' => $this->options(),
            'can' => ['create' => $request->user()->can('assets.create'), 'export' => $request->user()->can('assets.export')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('assets.create');
        $asset = $this->assets->register($this->validated($request), $request->user());

        return to_route('logistics.assets.show', $asset)->with('success', "Aset {$asset->code} terdaftar.");
    }

    public function show(Request $request, Asset $asset): Response
    {
        Gate::authorize('assets.view');
        $asset->load(['category:id,name', 'item:id,code,name', 'warehouse:id,name', 'workUnit:id,name', 'responsible:id,name', 'sourceDocument:id,number', 'events.user:id,name', 'events.vendor:id,name', 'files.user:id,name']);

        return Inertia::render('logistics/assets/show', [
            'asset' => [
                ...$this->row($asset),
                'item' => $asset->item ? "{$asset->item->code} — {$asset->item->name}" : null,
                'source_document' => $asset->sourceDocument ? ['id' => $asset->sourceDocument->id, 'number' => $asset->sourceDocument->number] : null,
                'acquisition_cost' => $asset->acquisition_cost === null ? null : (float) $asset->acquisition_cost,
                'notes' => $asset->notes,
                'values' => $asset->only(['name', 'category_id', 'logistic_item_id', 'brand', 'model', 'serial_no', 'warehouse_id', 'work_unit_id', 'responsible_user_id', 'condition', 'notes'])
                    + ['acquired_at' => $asset->acquired_at?->toDateString(), 'acquisition_cost' => $asset->acquisition_cost, 'next_maintenance_at' => $asset->next_maintenance_at?->toDateString()],
            ],
            'events' => $asset->events->map(fn (AssetEvent $event) => [
                'id' => $event->id, 'type' => $event->type, 'type_label' => config("logistics.asset_events.{$event->type}", $event->type), 'event_date' => $event->event_date->toDateString(),
                'vendor' => $event->vendor?->name, 'cost' => $event->cost === null ? null : (float) $event->cost, 'borrower' => $event->borrower, 'due_at' => $event->due_at?->toDateString(),
                'next_due_at' => $event->next_due_at?->toDateString(), 'condition_label' => $event->condition ? config("logistics.asset_conditions.{$event->condition}") : null,
                'description' => $event->description, 'user' => $event->user?->name,
            ])->values(),
            'files' => $asset->files->map(fn ($file) => DocumentPresenter::file($file))->values(),
            'options' => $this->options(),
            'can' => ['update' => $request->user()->can('assets.update') && $asset->status !== 'disposed'],
        ]);
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('assets.update');
        $data = $this->validated($request, $asset);
        unset($data['code']);
        $this->assets->update($asset, $data, $request->user());

        return back()->with('success', 'Data aset diperbarui.');
    }

    public function record(Request $request, Asset $asset): RedirectResponse
    {
        Gate::authorize('assets.update');
        $validated = $request->validate([
            'type' => ['required', Rule::in(['maintenance', 'repair', 'calibration', 'loan', 'return', 'assignment', 'condition', 'disposal'])],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'vendor_id' => ['nullable', Rule::exists('vendors', 'id')],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'borrower' => ['nullable', 'string', 'max:150'],
            'due_at' => ['nullable', 'date', 'after_or_equal:event_date'],
            'next_due_at' => ['nullable', 'date', 'after:event_date'],
            'condition' => ['nullable', Rule::in(array_keys(config('logistics.asset_conditions')))],
            'finished' => ['boolean'],
            'work_unit_id' => ['nullable', Rule::exists('work_units', 'id')],
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')],
            'responsible_user_id' => ['nullable', Rule::exists('users', 'id')->whereNull('hospital_id')],
            'description' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['type' => 'jenis', 'event_date' => 'tanggal', 'cost' => 'biaya', 'borrower' => 'peminjam', 'due_at' => 'batas kembali', 'next_due_at' => 'jadwal berikutnya', 'description' => 'keterangan']);

        $this->assets->record($asset, $validated['type'], [...$validated, 'finished' => $request->boolean('finished', true)], $request->user());

        return back()->with('success', 'Riwayat aset dicatat.');
    }

    public function upload(Request $request, Asset $asset, DocumentBook $book): RedirectResponse
    {
        Gate::authorize('assets.update');
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'kind' => ['required', Rule::in(array_keys(config('logistics.file_kinds')))],
        ], attributes: ['file' => 'berkas']);
        $book->storeFile($asset, $validated['file'], $validated['kind'], $request->user());

        return back()->with('success', 'Berkas diunggah.');
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('assets.export');
        $query = $this->filtered($request)->with(['category:id,name', 'warehouse:id,name', 'workUnit:id,name', 'responsible:id,name'])->orderBy('code');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode', 'Nama', 'Kategori', 'Merek/Model', 'Nomor seri', 'Tanggal perolehan', 'Nilai perolehan', 'Lokasi', 'Penanggung jawab', 'Kondisi', 'Status', 'Pemeliharaan berikutnya', 'Peminjam']);
            $query->chunk(500, function ($assets) use ($out): void {
                foreach ($assets as $asset) {
                    $row = $this->row($asset);
                    fputcsv($out, [$row['code'], $row['name'], $row['category'], trim("{$asset->brand} {$asset->model}"), $asset->serial_no, $asset->acquired_at ? Format::date($asset->acquired_at) : '',
                        $asset->acquisition_cost, $row['location'], $row['responsible'], $row['condition_label'], $row['status_label'],
                        $asset->next_maintenance_at ? Format::date($asset->next_maintenance_at) : '', $asset->borrower]);
                }
            });
            fclose($out);
        }, 'register-aset-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<Asset>
     */
    protected function filtered(Request $request): Builder
    {
        $horizon = today()->addDays((int) config('udd.logistics.maintenance_warning_days', 14));

        return Asset::query()
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')), fn (Builder $q) => $q->where('status', '!=', 'disposed'))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->input('due') === 'maintenance', fn (Builder $q) => $q->whereNotNull('next_maintenance_at')->whereDate('next_maintenance_at', '<=', $horizon))
            ->when($request->input('due') === 'loan', fn (Builder $q) => $q->where('status', 'loaned')->whereNotNull('loan_due_at')->whereDate('loan_due_at', '<', today()))
            ->when($request->filled('search'), function (Builder $q) use ($request): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%';
                $q->where(fn (Builder $s) => $s->where('code', 'like', $term)->orWhere('name', 'like', $term)->orWhere('serial_no', 'like', $term)->orWhere('brand', 'like', $term));
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?Asset $asset = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:40', Rule::unique('assets', 'code')->ignore($asset?->id)],
            'name' => ['required', 'string', 'max:200'],
            'category_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'logistic-categories')],
            'logistic_item_id' => ['nullable', Rule::exists('logistic_items', 'id')],
            'brand' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_no' => ['nullable', 'string', 'max:80'],
            'acquired_at' => ['nullable', 'date', 'before_or_equal:today'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'source_document_id' => ['nullable', Rule::exists('logistic_documents', 'id')->where('type', 'goods_receipt')],
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')],
            'work_unit_id' => ['nullable', Rule::exists('work_units', 'id')],
            'responsible_user_id' => ['nullable', Rule::exists('users', 'id')->whereNull('hospital_id')],
            'condition' => ['required', Rule::in(array_keys(config('logistics.asset_conditions')))],
            'next_maintenance_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['name' => 'nama aset', 'acquired_at' => 'tanggal perolehan', 'acquisition_cost' => 'nilai perolehan', 'condition' => 'kondisi']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(Asset $asset): array
    {
        $horizon = today()->addDays((int) config('udd.logistics.maintenance_warning_days', 14));

        return [
            'id' => $asset->id, 'code' => $asset->code, 'name' => $asset->name, 'category' => $asset->category?->name, 'brand' => $asset->brand, 'model' => $asset->model,
            'serial_no' => $asset->serial_no, 'acquired_at' => $asset->acquired_at?->toDateString(),
            'location' => $asset->workUnit?->name ?? $asset->warehouse?->name, 'responsible' => $asset->responsible?->name,
            'condition' => $asset->condition, 'condition_label' => config("logistics.asset_conditions.{$asset->condition}"),
            'status' => $asset->status, 'status_label' => config("logistics.asset_statuses.{$asset->status}"),
            'borrower' => $asset->borrower, 'loan_due_at' => $asset->loan_due_at?->toDateString(),
            'loan_overdue' => $asset->status === 'loaned' && $asset->loan_due_at?->lt(today()),
            'next_maintenance_at' => $asset->next_maintenance_at?->toDateString(),
            'maintenance_due' => $asset->status !== 'disposed' && $asset->next_maintenance_at !== null && $asset->next_maintenance_at->lte($horizon),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function options(): array
    {
        return [
            'categories' => ReferenceItem::query()->ofType('logistic-categories')->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'items' => LogisticItem::query()->where('is_asset', true)->orderBy('name')->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'work_units' => WorkUnit::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->whereNull('hospital_id')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::query()->orderBy('name')->get(['id', 'name']),
            'receipts' => LogisticDocument::query()->where('type', 'goods_receipt')->where('status', 'posted')->latest('id')->limit(100)->get(['id', 'number']),
            'statuses' => config('logistics.asset_statuses'),
            'conditions' => config('logistics.asset_conditions'),
            'events' => collect(config('logistics.asset_events'))->except('registered')->all(),
            'file_kinds' => config('logistics.file_kinds'),
        ];
    }
}
