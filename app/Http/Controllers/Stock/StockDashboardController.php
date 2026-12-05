<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodUnit;
use App\Models\LabParameter;
use App\Models\LabTest;
use App\Models\ReferenceItem;
use App\Models\StockAdjustment;
use App\Models\StorageTemperatureLog;
use App\Services\Stock\StockOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockDashboardController extends Controller
{
    public function __invoke(Request $request, StockOverview $overview): Response
    {
        Gate::authorize('blood-stock.view');
        $days = $overview->nearExpiryDays();

        return Inertia::render('stock/dashboard', [
            'types' => ReferenceItem::query()->ofType('blood-components')->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name']),
            'counts' => $overview->counts(),
            'groups' => collect(config('stock.abo'))->flatMap(fn (string $abo) => collect(config('stock.rh'))->map(fn ($label, $rh) => ['abo' => $abo, 'rh' => $rh, 'label' => $abo.$label])->values())->values(),
            'alerts' => $overview->thresholdAlerts(),
            'nearExpiry' => BloodComponent::query()->whereIn('status', ['released', 'quarantine'])->where('expires_at', '<=', now()->addDays($days))->with('componentType:id,code')
                ->orderBy('expires_at')->limit(20)->get()
                ->map(fn (BloodComponent $component) => [
                    'id' => $component->id,
                    'component_number' => $component->component_number,
                    'type' => $component->componentType->code,
                    'blood_group' => $component->bloodGroupLabel(),
                    'status' => $component->status,
                    'expires_at' => $component->expires_at->toIso8601String(),
                    'expired' => $component->isExpired(),
                ]),
            'nearExpiryDays' => $days,
            'work' => [
                'lab_pending' => BloodUnit::query()->where('lab_status', 'pending')->where('processing_status', '!=', 'voided')->count(),
                'lab_validation' => LabTest::query()->where('status', 'submitted')->count(),
                'processing' => BloodUnit::query()->where('processing_status', 'pending')->count(),
                'ready_to_release' => BloodComponent::query()->where('status', 'quarantine')->where('expires_at', '>', now())->whereHas('unit', fn ($q) => $q->where('lab_status', 'pass'))->count(),
                'unfit_or_expired' => BloodComponent::query()->whereIn('status', ['unfit', 'expired'])->count(),
                'adjustments' => StockAdjustment::query()->where('status', 'pending')->count(),
                'temperature_alerts' => StorageTemperatureLog::query()->where('out_of_range', true)->where('recorded_at', '>=', now()->subDay())->count(),
            ],
            'parametersConfigured' => LabParameter::query()->where('is_active', true)->where('required_for_release', true)->exists(),
            'recent' => BloodMovement::query()->with(['component:id,component_number', 'performer:id,name'])->latest('id')->limit(10)->get()
                ->map(fn (BloodMovement $movement) => [
                    'id' => $movement->id,
                    'component_id' => $movement->blood_component_id,
                    'component_number' => $movement->component->component_number,
                    'type_label' => config("stock.movement_types.{$movement->type}"),
                    'quantity' => $movement->quantity,
                    'occurred_at' => $movement->occurred_at->toIso8601String(),
                    'performer' => $movement->performer?->name,
                ]),
        ]);
    }
}
