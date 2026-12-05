<?php

namespace App\Http\Controllers\Stock;

use App\Actions\Stock\ProcessBloodUnit;
use App\Http\Controllers\Controller;
use App\Models\BloodUnit;
use App\Models\ReferenceItem;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengolahan kantong primer menjadi produk darah.
 */
class ProcessingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('blood-processing.create');

        $records = TableQuery::fromRequest($request, sortable: ['collected_at'], searchable: ['bag_number'], defaultSort: 'collected_at', defaultDirection: 'asc')
            ->apply(BloodUnit::query()->where('processing_status', 'pending')->with('donation:id,donation_number'));

        return Inertia::render('stock/processing-index', [
            'records' => $records->through(fn (BloodUnit $unit) => [
                'id' => $unit->id,
                'bag_number' => $unit->bag_number,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'hours_since_collection' => (int) $unit->collected_at->diffInHours(now()),
                'lab_status' => $unit->lab_status,
                'blood_group' => $unit->bloodGroupLabel(),
            ]),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page']),
        ]);
    }

    public function create(BloodUnit $unit): Response|RedirectResponse
    {
        Gate::authorize('blood-processing.create');

        if ($unit->processing_status !== 'pending') {
            return to_route('stock.processing.index')->with('error', "Kantong {$unit->bag_number} sudah diolah atau donasinya dibatalkan.");
        }

        $unit->load('donation.bagType');

        return Inertia::render('stock/process', [
            'unit' => [
                'id' => $unit->id,
                'bag_number' => $unit->bag_number,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'lab_status' => $unit->lab_status,
                'blood_group' => $unit->bloodGroupLabel(),
                'bag_type' => $unit->donation->bagType?->name,
                'volume_ml' => $unit->donation->volume_ml,
            ],
            'types' => ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
            'locations' => ReferenceItem::query()->ofType('storage-locations')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
        ]);
    }

    public function store(Request $request, BloodUnit $unit, ProcessBloodUnit $processor): RedirectResponse
    {
        Gate::authorize('blood-processing.create');
        $now = now()->addMinutes(5)->toDateTimeString();

        $validated = $request->validate([
            'produced_at' => ['required', 'date', "before_or_equal:{$now}", 'after_or_equal:'.$unit->collected_at->toDateTimeString()],
            'products' => ['required', 'array', 'min:1', 'max:8'],
            'products.*.component_type_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'blood-components')->where('is_active', true)->whereNull('deleted_at')],
            'products.*.volume_ml' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'products.*.expires_at' => ['required', 'date', 'after:produced_at'],
            'products.*.storage_location_id' => ['required', Rule::exists('reference_items', 'id')->where('type', 'storage-locations')->where('is_active', true)->whereNull('deleted_at')],
        ], attributes: [
            'produced_at' => 'waktu pengolahan', 'products' => 'produk', 'products.*.component_type_id' => 'jenis komponen',
            'products.*.volume_ml' => 'volume', 'products.*.expires_at' => 'tanggal kedaluwarsa', 'products.*.storage_location_id' => 'lokasi penyimpanan',
        ]);

        $types = ReferenceItem::query()->whereIn('id', collect($validated['products'])->pluck('component_type_id'))->pluck('code', 'id');
        $products = collect($validated['products'])->map(fn (array $product) => [...$product, 'code' => $types[$product['component_type_id']]])->all();

        if (collect($products)->sum(fn ($product) => (int) ($product['volume_ml'] ?? 0)) > 2000) {
            throw ValidationException::withMessages(['products' => 'Total volume produk tidak wajar. Periksa kembali.']);
        }

        $components = $processor->handle($unit, $products, Carbon::parse($validated['produced_at']), $request->user());

        return to_route('stock.components.show', $components->first())->with('success', $components->count().' produk dicatat dan masuk karantina.');
    }
}
