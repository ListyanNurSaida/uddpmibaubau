<?php

namespace App\Services\Logistics;

use App\Models\Asset;
use App\Models\LogisticDocument;
use App\Models\LogisticItem;
use App\Models\LogisticStockLot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saldo, peringatan stok minimum/kedaluwarsa, dan antrean pekerjaan logistik.
 */
class LogisticsOverview
{
    /**
     * Barang + saldo (opsional per gudang) sebagai kolom stock_quantity.
     *
     * @return Builder<LogisticItem>
     */
    public function balances(?int $warehouseId = null): Builder
    {
        $sum = LogisticStockLot::query()->selectRaw('COALESCE(SUM(quantity), 0)')
            ->whereColumn('logistic_stock_lots.logistic_item_id', 'logistic_items.id')
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));

        return LogisticItem::query()->select('logistic_items.*')->selectSub($sum, 'stock_quantity');
    }

    /**
     * @param  Builder<LogisticItem>  $query
     */
    public function whereStatus(Builder $query, string $status, ?int $warehouseId = null): void
    {
        $stock = '('.$this->sumSql($warehouseId).')';

        match ($status) {
            'out' => $query->whereRaw("{$stock} <= 0"),
            'low' => $query->where('min_stock', '>', 0)->whereRaw("{$stock} < min_stock"),
            'over' => $query->whereNotNull('max_stock')->where('max_stock', '>', 0)->whereRaw("{$stock} > max_stock"),
            default => null,
        };
    }

    public static function status(LogisticItem $item, float $stock): string
    {
        return match (true) {
            $stock <= 0 => 'out',
            (float) $item->min_stock > 0 && $stock < (float) $item->min_stock => 'low',
            $item->max_stock !== null && (float) $item->max_stock > 0 && $stock > (float) $item->max_stock => 'over',
            default => 'ok',
        };
    }

    /**
     * @return Builder<LogisticStockLot>
     */
    public function expiringLots(?int $days = null): Builder
    {
        $days ??= (int) config('udd.logistics.expiry_warning_days', 90);

        return LogisticStockLot::query()->where('quantity', '>', 0)->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', today())->whereDate('expiry_date', '<=', today()->addDays($days));
    }

    /**
     * @return Builder<LogisticStockLot>
     */
    public function expiredLots(): Builder
    {
        return LogisticStockLot::query()->where('quantity', '>', 0)->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today());
    }

    /**
     * @return array<string, int>
     */
    public function alerts(): array
    {
        $low = $this->balances()->where('is_active', true);
        $this->whereStatus($low, 'low');
        $out = $this->balances()->where('is_active', true)->where('min_stock', '>', 0);
        $this->whereStatus($out, 'out');
        $maintenanceHorizon = today()->addDays((int) config('udd.logistics.maintenance_warning_days', 14));

        return [
            'low_stock' => $low->count(),
            'out_of_stock' => $out->count(),
            'expiring' => $this->expiringLots()->count(),
            'expired' => $this->expiredLots()->count(),
            'maintenance_due' => Asset::query()->where('status', '!=', 'disposed')->whereNotNull('next_maintenance_at')->whereDate('next_maintenance_at', '<=', $maintenanceHorizon)->count(),
            'loans_overdue' => Asset::query()->where('status', 'loaned')->whereNotNull('loan_due_at')->whereDate('loan_due_at', '<', today())->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function queues(): array
    {
        $count = fn (string $type, array $statuses) => LogisticDocument::query()->where('type', $type)->whereIn('status', $statuses)->count();
        $deadline = now()->subHours((int) config('udd.logistics.emergency_approval_hours', 24));

        return [
            'purchase_requests' => $count('purchase_request', ['submitted']),
            'receipts_inspection' => $count('goods_receipt', ['inspection']),
            'issue_requests' => $count('issue_request', ['submitted']),
            'issues_to_prepare' => $count('issue_request', ['approved']),
            'issues_unconfirmed' => $count('issue_request', ['issued']),
            'emergency_pending' => LogisticDocument::query()->where('type', 'issue_request')->where('emergency', true)->whereNull('approved_at')->whereIn('status', ['issued', 'received'])->count(),
            'emergency_overdue' => LogisticDocument::query()->where('type', 'issue_request')->where('emergency', true)->whereNull('approved_at')->whereIn('status', ['issued', 'received'])->where('posted_at', '<', $deadline)->count(),
            'writeoffs' => $count('writeoff', ['submitted']),
            'opnames' => $count('opname', ['counting', 'submitted']),
        ];
    }

    protected function sumSql(?int $warehouseId): string
    {
        return DB::table('logistic_stock_lots')->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('logistic_stock_lots.logistic_item_id', 'logistic_items.id')
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->toRawSql();
    }
}
