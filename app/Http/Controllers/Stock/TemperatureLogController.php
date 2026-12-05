<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Models\StorageTemperatureLog;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pencatatan suhu manual per lokasi penyimpanan. Rentang suhu diambil dari
 * Master Data → Lokasi Penyimpanan (diisi sesuai SOP). Integrasi sensor
 * otomatis belum tersedia.
 */
class TemperatureLogController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('blood-stock.view');

        $records = TableQuery::fromRequest($request, sortable: ['recorded_at'], searchable: [], defaultSort: 'recorded_at')
            ->apply(StorageTemperatureLog::query()
                ->when($request->filled('storage_location_id'), fn ($q) => $q->where('storage_location_id', $request->integer('storage_location_id')))
                ->when($request->boolean('alerts'), fn ($q) => $q->where('out_of_range', true))
                ->with(['location:id,name,attributes', 'recorder:id,name']));

        return Inertia::render('stock/temperatures', [
            'records' => $records->through(fn (StorageTemperatureLog $log) => [
                'id' => $log->id,
                'location' => $log->location?->name,
                'range' => $this->range($log->location),
                'temperature' => $log->temperature,
                'out_of_range' => $log->out_of_range,
                'action_taken' => $log->action_taken,
                'recorder' => $log->recorder?->name,
                'recorded_at' => $log->recorded_at->toIso8601String(),
            ]),
            'locations' => ReferenceItem::query()->ofType('storage-locations')->active()->orderBy('name')->get(['id', 'name', 'attributes'])
                ->map(fn (ReferenceItem $location) => ['id' => $location->id, 'name' => $location->name, 'range' => $this->range($location), 'min' => $location->attributes['temp_min'] ?? null, 'max' => $location->attributes['temp_max'] ?? null]),
            'query' => $request->only(['storage_location_id', 'alerts', 'sort', 'direction', 'per_page', 'page']),
            'can' => ['create' => $request->user()->can('blood-stock.create')],
        ]);
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('blood-stock.create');
        $validated = $request->validate([
            'storage_location_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'storage-locations')->where('is_active', true)->whereNull('deleted_at')],
            'temperature' => ['required', 'numeric', 'between:-100,60'],
            'action_taken' => ['nullable', 'string', 'max:500'],
        ], attributes: ['storage_location_id' => 'lokasi', 'temperature' => 'suhu', 'action_taken' => 'tindakan']);

        $location = ReferenceItem::query()->findOrFail($validated['storage_location_id']);
        $min = $location->attributes['temp_min'] ?? null;
        $max = $location->attributes['temp_max'] ?? null;
        $out = ($min !== null && $validated['temperature'] < $min) || ($max !== null && $validated['temperature'] > $max);

        if ($out && blank($validated['action_taken'] ?? null)) {
            return back()->withErrors(['action_taken' => 'Suhu di luar rentang lokasi ini. Catat tindakan yang dilakukan.'])->withInput();
        }

        $log = StorageTemperatureLog::query()->create([...$validated, 'recorded_at' => now(), 'out_of_range' => $out, 'recorded_by' => $request->user()->id]);

        if ($out) {
            $auditLogger->log('storage_temperature.out_of_range', $log, newValues: ['location' => $location->name, 'temperature' => $log->temperature], reason: $log->action_taken);
        }

        return back()->with($out ? 'error' : 'success', $out ? 'Suhu di luar rentang tercatat sebagai peringatan.' : 'Suhu dicatat.');
    }

    protected function range(?ReferenceItem $location): ?string
    {
        $min = $location?->attributes['temp_min'] ?? null;
        $max = $location?->attributes['temp_max'] ?? null;

        return $min === null && $max === null ? null : ($min ?? '…').' s.d. '.($max ?? '…').' °C';
    }
}
