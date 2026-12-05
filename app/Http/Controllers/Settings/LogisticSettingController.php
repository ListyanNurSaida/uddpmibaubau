<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LogisticSettingController extends Controller
{
    public const MASTER_TYPES = ['logistic-categories', 'logistic-units'];

    public function index(Request $request, NumberGenerator $numbers): Response
    {
        Gate::authorize('logistic-settings.view');

        return Inertia::render('settings-admin/logistics', [
            'settings' => [
                'expiry_warning_days' => (int) config('udd.logistics.expiry_warning_days', 90),
                'maintenance_warning_days' => (int) config('udd.logistics.maintenance_warning_days', 14),
                'emergency_approval_hours' => (int) config('udd.logistics.emergency_approval_hours', 24),
                'separate_inspection' => (bool) config('udd.logistics.separate_inspection', true),
            ],
            'numbering' => collect(config('logistics.numbering'))->map(fn (string $format, string $key) => [
                'key' => $key,
                'label' => config("logistics.types.{$key}.label", 'Register aset'),
                'format' => $format,
                'next' => $numbers->preview("logistics.numbering.{$key}"),
            ])->values(),
            'masters' => collect(self::MASTER_TYPES)->map(fn (string $type) => [
                'type' => $type,
                'label' => config("master-data.{$type}.label"),
                'count' => ReferenceItem::query()->ofType($type)->count(),
                'missing' => collect(array_keys(config("logistics.default_masters.{$type}", [])))->diff(ReferenceItem::withTrashed()->ofType($type)->pluck('code'))->count(),
            ]),
            'can' => ['update' => $request->user()->can('logistic-settings.update'), 'masterData' => $request->user()->can('master-data.view')],
        ]);
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        Gate::authorize('logistic-settings.update');
        $validated = $request->validate([
            'expiry_warning_days' => ['required', 'integer', 'min:1', 'max:730'],
            'maintenance_warning_days' => ['required', 'integer', 'min:0', 'max:180'],
            'emergency_approval_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'separate_inspection' => ['boolean'],
        ], attributes: [
            'expiry_warning_days' => 'peringatan kedaluwarsa', 'maintenance_warning_days' => 'peringatan pemeliharaan', 'emergency_approval_hours' => 'batas pengesahan darurat',
        ]);
        $validated['separate_inspection'] = $request->boolean('separate_inspection');

        $settings->setMany(collect($validated)->mapWithKeys(fn ($value, string $key) => ["udd.logistics.{$key}" => $value])->all(), $request->user(), 'settings.logistics_updated');

        return back()->with('success', 'Pengaturan logistik disimpan.');
    }

    /**
     * Muat kategori dan satuan bawaan yang belum ada.
     */
    public function loadDefaults(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('logistic-settings.update');
        $created = 0;

        foreach (self::MASTER_TYPES as $type) {
            foreach (array_keys(config("logistics.default_masters.{$type}", [])) as $index => $code) {
                $record = ReferenceItem::withTrashed()->firstOrCreate(['type' => $type, 'code' => $code], ['name' => config("logistics.default_masters.{$type}")[$code], 'sort_order' => $index + 1, 'is_active' => true]);
                $created += $record->wasRecentlyCreated ? 1 : 0;
            }
        }

        $audit->log('settings.logistic_masters_loaded', metadata: ['created' => $created]);

        return back()->with('success', "{$created} kategori/satuan bawaan ditambahkan.");
    }
}
