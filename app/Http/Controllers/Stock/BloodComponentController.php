<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodRequestAllocation;
use App\Models\ReferenceItem;
use App\Models\StockAdjustment;
use App\Services\Audit\AuditLogger;
use App\Services\Stock\ReleaseRequirements;
use App\Support\Barcode\Code128;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BloodComponentController extends Controller
{
    public const FILTERS = ['search', 'status', 'component_type_id', 'abo', 'rh', 'storage_location_id', 'expiring'];

    public function index(Request $request): Response
    {
        Gate::authorize('blood-stock.view');

        $records = TableQuery::fromRequest($request, sortable: ['component_number', 'expires_at', 'produced_at'], searchable: [], defaultSort: 'expires_at', defaultDirection: 'asc')
            ->apply($this->filtered($request)->with(['componentType:id,code,name', 'storageLocation:id,name']));

        return Inertia::render('stock/components', [
            'records' => $records->through(fn (BloodComponent $component) => $this->row($component)),
            'query' => $request->only([...self::FILTERS, 'sort', 'direction', 'per_page', 'page']),
            'options' => self::options(),
            'nearExpiryDays' => (int) config('udd.stock.near_expiry_days'),
            'can' => ['export' => $request->user()->can('blood-stock.export')],
        ]);
    }

    public function show(Request $request, BloodComponent $component, ReleaseRequirements $requirements): Response
    {
        Gate::authorize('blood-stock.view');
        $component->load(['unit.donation', 'componentType', 'storageLocation', 'hospital:id,name', 'movements' => fn ($q) => $q->with(['performer:id,name', 'approver:id,name', 'hospital:id,name', 'fromLocation:id,name', 'toLocation:id,name'])]);
        $user = $request->user();
        $unit = $component->unit;

        return Inertia::render('stock/component-show', [
            'component' => [
                ...$this->row($component),
                'volume_ml' => $component->volume_ml,
                'status_reason' => $component->status_reason,
                'hospital' => $component->hospital?->name,
                'released_at' => $component->released_at?->toIso8601String(),
                'barcode' => Code128::dataUri($component->component_number, 2, 50),
            ],
            'trace' => [
                'bag_number' => $unit->bag_number,
                'unit_id' => $unit->id,
                'lab_status' => $unit->lab_status,
                'lab_test_id' => $unit->lab_test_id,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'donation_id' => $unit->donation_id,
                'donation_number' => $unit->donation->donation_number,
                'siblings' => $unit->components()->whereKeyNot($component->id)->with('componentType:id,code')->get()
                    ->map(fn (BloodComponent $item) => ['id' => $item->id, 'component_number' => $item->component_number, 'type' => $item->componentType->code, 'status' => $item->status]),
            ],
            'movements' => $component->movements->map(fn (BloodMovement $movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'type_label' => config("stock.movement_types.{$movement->type}"),
                'quantity' => $movement->quantity,
                'from_status' => $movement->from_status,
                'to_status' => $movement->to_status,
                'from_location' => $movement->fromLocation?->name,
                'to_location' => $movement->toLocation?->name,
                'hospital' => $movement->hospital?->name,
                'reference' => $movement->reference,
                'reason' => $movement->reason,
                'has_evidence' => $movement->evidence_path !== null,
                'performer' => $movement->performer?->name,
                'approver' => $movement->approver?->name,
                'occurred_at' => $movement->occurred_at->toIso8601String(),
            ]),
            'checklist' => $component->status === 'quarantine' ? $requirements->checklist($component) : null,
            'allocations' => BloodRequestAllocation::query()->where('blood_component_id', $component->id)->with(['request:id,request_number,hospital_id', 'request.hospital:id,name', 'dispatch:id,dispatch_number'])->orderBy('id')->get()
                ->map(fn (BloodRequestAllocation $allocation) => [
                    'id' => $allocation->id,
                    'request_id' => $allocation->blood_request_id,
                    'request_number' => $allocation->request->request_number,
                    'hospital' => $allocation->request->hospital?->name,
                    'status' => config("stock.allocation_statuses.{$allocation->status}"),
                    'dispatch_number' => $allocation->dispatch?->dispatch_number,
                    'hospital_status' => $allocation->hospital_status,
                    'hospital_status_label' => $allocation->hospital_status ? config("stock.hospital_statuses.{$allocation->hospital_status}") : null,
                    'hospital_status_at' => $allocation->hospital_status_at?->toIso8601String(),
                    'hospital_status_reason' => $allocation->hospital_status_reason,
                    'return_received_at' => $allocation->return_received_at?->toIso8601String(),
                    'cancelled_reason' => $allocation->cancelled_reason,
                ]),
            'nearExpiryDays' => (int) config('udd.stock.near_expiry_days'),
            'pendingAdjustment' => StockAdjustment::query()->where('blood_component_id', $component->id)->where('status', 'pending')->exists(),
            'options' => [
                'locations' => self::options()['locations'],
            ],
            'can' => [
                'release' => $user->can('blood-release.approve') && $component->status === 'quarantine',
                'hold' => $user->can('blood-stock.create') && $component->status === 'released',
                'transfer' => $user->can('blood-stock.create') && $component->isInStock(),
                'return' => $user->can('blood-stock.create') && $component->status === 'distributed',
                'discard' => $user->can('blood-disposal.create') && $component->isInStock(),
                'adjust' => $user->can('stock-adjustments.create') && ($component->isInStock() || $component->status === 'written_off'),
                'viewLab' => $user->can('lab-results.view'),
                'print' => $user->can('blood-stock.print'),
            ],
        ]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        Gate::authorize('blood-stock.view');
        $code = strtoupper(trim((string) $request->query('code')));
        $component = $code === '' ? null : BloodComponent::query()->where('component_number', $code)->first();

        if ($component) {
            return to_route('stock.components.show', $component);
        }

        return to_route('stock.components.index', ['search' => $code]);
    }

    public function evidence(BloodMovement $movement): StreamedResponse
    {
        Gate::authorize('blood-stock.view');
        abort_if($movement->evidence_path === null || ! Storage::disk('local')->exists($movement->evidence_path), 404);

        return Storage::disk('local')->response($movement->evidence_path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('blood-stock.export');
        $query = $this->filtered($request)->with(['componentType:id,code,name', 'storageLocation:id,name', 'unit:id,bag_number'])->orderBy('expires_at');
        $auditLogger->log('blood_stock.exported', metadata: ['rows' => (clone $query)->count(), 'filters' => $request->only(self::FILTERS)]);
        $statuses = config('stock.component_statuses');

        return response()->streamDownload(function () use ($query, $statuses): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No. Produk', 'No. Kantong Asal', 'Komponen', 'Gol. Darah', 'Volume (ml)', 'Diproduksi', 'Kedaluwarsa', 'Lokasi', 'Status'], ';');

            $query->chunk(500, function ($components) use ($handle, $statuses): void {
                foreach ($components as $component) {
                    fputcsv($handle, [
                        $component->component_number, $component->unit->bag_number, $component->componentType->name, $component->bloodGroupLabel() ?? 'Belum dikonfirmasi',
                        $component->volume_ml, $component->produced_at->format('d/m/Y H:i'), $component->expires_at->format('d/m/Y H:i'),
                        $component->storageLocation?->name, $statuses[$component->status] ?? $component->status,
                    ], ';');
                }
            });

            fclose($handle);
        }, 'stok-darah-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<BloodComponent>
     */
    protected function filtered(Request $request): Builder
    {
        $search = strtoupper(trim((string) $request->input('search')));
        $status = $request->input('status', 'in_stock');

        return BloodComponent::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('component_number', 'like', "%{$search}%")))
            ->when($status === 'in_stock', fn (Builder $q) => $q->inStock())
            ->when($status === 'available', fn (Builder $q) => $q->available())
            ->when(array_key_exists((string) $status, config('stock.component_statuses')), fn (Builder $q) => $q->where('status', $status))
            ->when($request->filled('component_type_id'), fn (Builder $q) => $q->where('component_type_id', $request->integer('component_type_id')))
            ->when($request->filled('abo'), fn (Builder $q) => $request->input('abo') === 'unknown' ? $q->whereNull('abo') : $q->where('abo', $request->input('abo')))
            ->when($request->filled('rh'), fn (Builder $q) => $q->where('rh', $request->input('rh')))
            ->when($request->filled('storage_location_id'), fn (Builder $q) => $q->where('storage_location_id', $request->integer('storage_location_id')))
            ->when($request->boolean('expiring'), fn (Builder $q) => $q->inStock()->where('expires_at', '<=', now()->addDays((int) config('udd.stock.near_expiry_days'))));
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(BloodComponent $component): array
    {
        return [
            'id' => $component->id,
            'component_number' => $component->component_number,
            'type' => $component->componentType?->name,
            'type_code' => $component->componentType?->code,
            'blood_group' => $component->bloodGroupLabel(),
            'status' => $component->status,
            'expired' => $component->isExpired(),
            'produced_at' => $component->produced_at->toIso8601String(),
            'expires_at' => $component->expires_at->toIso8601String(),
            'location' => $component->storageLocation?->name,
            'storage_location_id' => $component->storage_location_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'types' => ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
            'locations' => ReferenceItem::query()->ofType('storage-locations')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
            'statuses' => collect(config('stock.component_statuses'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'abo' => config('stock.abo'),
            'rh' => collect(config('stock.rh'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ];
    }
}
