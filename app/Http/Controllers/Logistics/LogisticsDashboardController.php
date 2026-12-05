<?php

namespace App\Http\Controllers\Logistics;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Services\Logistics\LogisticsOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ringkasan logistik: peringatan stok, kedaluwarsa, aset, dan antrean kerja.
 */
class LogisticsDashboardController extends Controller
{
    public function __invoke(Request $request, LogisticsOverview $overview): Response
    {
        Gate::authorize('logistic-stock.view');

        $low = $overview->balances()->with('unit:id,name')->where('is_active', true);
        $overview->whereStatus($low, 'low');

        $lot = fn (LogisticStockLot $lot) => [
            'id' => $lot->id, 'item_id' => $lot->logistic_item_id, 'item_name' => $lot->item->name, 'unit' => $lot->item->unit?->name, 'warehouse' => $lot->warehouse->name,
            'label' => $lot->label(), 'quantity' => (float) $lot->quantity, 'expiry_date' => $lot->expiry_date?->toDateString(),
            'days_left' => $lot->expiry_date ? (int) today()->diffInDays($lot->expiry_date, false) : null,
        ];

        return Inertia::render('logistics/dashboard', [
            'alerts' => $overview->alerts(),
            'queues' => $overview->queues(),
            'lowStock' => $low->orderByRaw('stock_quantity - min_stock')->limit(8)->get()->map(fn (LogisticItem $item) => [
                'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'unit' => $item->unit?->name,
                'stock' => round((float) $item->getAttribute('stock_quantity'), 3), 'min_stock' => (float) $item->min_stock,
            ]),
            'expiring' => $overview->expiringLots()->with(['item.unit:id,name', 'warehouse:id,name'])->orderBy('expiry_date')->limit(8)->get()->map($lot),
            'expired' => $overview->expiredLots()->with(['item.unit:id,name', 'warehouse:id,name'])->orderBy('expiry_date')->limit(8)->get()->map($lot),
            'emergencies' => LogisticDocument::query()->where('type', 'issue_request')->where('emergency', true)->whereNull('approved_at')
                ->whereIn('status', ['issued', 'received'])->with('workUnit:id,name')->orderBy('posted_at')->limit(8)->get()
                ->map(fn (LogisticDocument $document) => [
                    'id' => $document->id, 'number' => $document->number, 'unit' => $document->workUnit?->name, 'posted_at' => $document->posted_at?->toIso8601String(),
                    'overdue' => $document->posted_at?->lt(now()->subHours((int) config('udd.logistics.emergency_approval_hours', 24))) ?? false,
                ]),
            'assets' => Asset::query()->where('status', '!=', 'disposed')
                ->where(fn ($q) => $q->where(fn ($m) => $m->whereNotNull('next_maintenance_at')->whereDate('next_maintenance_at', '<=', today()->addDays((int) config('udd.logistics.maintenance_warning_days', 14))))
                    ->orWhere(fn ($l) => $l->where('status', 'loaned')->whereNotNull('loan_due_at')->whereDate('loan_due_at', '<', today())))
                ->orderBy('next_maintenance_at')->limit(8)->get()
                ->map(fn (Asset $asset) => [
                    'id' => $asset->id, 'code' => $asset->code, 'name' => $asset->name, 'next_maintenance_at' => $asset->next_maintenance_at?->toDateString(),
                    'loan_due_at' => $asset->status === 'loaned' ? $asset->loan_due_at?->toDateString() : null, 'borrower' => $asset->borrower,
                ]),
            'recent' => LogisticMovement::query()->with(['item:id,name', 'warehouse:id,name', 'document:id,number'])->latest('id')->limit(10)->get()
                ->map(fn (LogisticMovement $movement) => [
                    'id' => $movement->id, 'document_id' => $movement->logistic_document_id, 'document_number' => $movement->document->number,
                    'type_label' => config("logistics.movement_types.{$movement->type}"), 'item_name' => $movement->item->name, 'warehouse' => $movement->warehouse->name,
                    'quantity' => (float) $movement->quantity, 'occurred_at' => $movement->occurred_at->toIso8601String(),
                ]),
            'settings' => [
                'expiry_warning_days' => (int) config('udd.logistics.expiry_warning_days', 90),
                'emergency_approval_hours' => (int) config('udd.logistics.emergency_approval_hours', 24),
            ],
        ]);
    }
}
