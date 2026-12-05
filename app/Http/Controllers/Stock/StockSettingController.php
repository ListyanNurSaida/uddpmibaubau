<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Models\StockThreshold;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockSettingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('stock-settings.view');

        return Inertia::render('settings-admin/stock', [
            'settings' => [
                'near_expiry_days' => (int) config('udd.stock.near_expiry_days'),
                'picking_policy' => config('udd.stock.picking_policy'),
                'public_enabled' => (bool) config('udd.stock.public_enabled'),
            ],
            'thresholds' => StockThreshold::query()->with('componentType:id,name')->orderBy('component_type_id')->orderBy('abo')->get()
                ->map(fn (StockThreshold $threshold) => [...$threshold->only(['id', 'component_type_id', 'abo', 'critical_below', 'low_below']), 'component' => $threshold->componentType?->name]),
            'types' => ReferenceItem::query()->ofType('blood-components')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
            'abo' => config('stock.abo'),
            'can' => ['update' => $request->user()->can('stock-settings.update')],
        ]);
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize('stock-settings.update');
        $validated = $request->validate([
            'near_expiry_days' => ['required', 'integer', 'min:0', 'max:60'],
            'picking_policy' => ['required', Rule::in(['fefo', 'fifo'])],
            'public_enabled' => ['boolean'],
        ], attributes: ['near_expiry_days' => 'penanda mendekati kedaluwarsa', 'picking_policy' => 'kebijakan pengeluaran']);

        $settings->setMany([
            'udd.stock.near_expiry_days' => (int) $validated['near_expiry_days'],
            'udd.stock.picking_policy' => $validated['picking_policy'],
            'udd.stock.public_enabled' => (bool) ($validated['public_enabled'] ?? false),
        ], $request->user(), 'settings.stock_updated');

        return back()->with('success', 'Pengaturan stok disimpan.');
    }

    public function saveThreshold(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('stock-settings.update');
        $validated = $request->validate([
            'component_type_id' => ['nullable', Rule::exists('reference_items', 'id')->where('type', 'blood-components')],
            'abo' => ['required', Rule::in(config('stock.abo'))],
            'critical_below' => ['required', 'integer', 'min:0', 'max:10000'],
            'low_below' => ['required', 'integer', 'min:0', 'max:10000', 'gte:critical_below'],
        ], attributes: ['abo' => 'golongan', 'critical_below' => 'batas kritis', 'low_below' => 'batas menipis']);

        $threshold = StockThreshold::query()->updateOrCreate(
            ['component_type_id' => $validated['component_type_id'] ?? null, 'abo' => $validated['abo']],
            ['critical_below' => $validated['critical_below'], 'low_below' => $validated['low_below']],
        );
        $auditLogger->log('stock_thresholds.saved', $threshold, newValues: $threshold->only(['component_type_id', 'abo', 'critical_below', 'low_below']));

        return back()->with('success', 'Ambang stok disimpan.');
    }

    public function deleteThreshold(StockThreshold $threshold, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('stock-settings.update');
        $threshold->delete();
        $auditLogger->log('stock_thresholds.deleted', $threshold, oldValues: $threshold->only(['component_type_id', 'abo']));

        return back()->with('success', 'Ambang stok dihapus.');
    }
}
