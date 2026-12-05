<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saldo per barang × gudang × lot (batch/kedaluwarsa/serial).
 * Hanya diubah oleh App\Services\Logistics\InventoryLedger.
 *
 * @property int $id
 * @property int $logistic_item_id
 * @property int $warehouse_id
 * @property string $lot_key
 * @property string $batch_no
 * @property Carbon|null $expiry_date
 * @property string $serial_no
 * @property string $quantity
 */
class LogisticStockLot extends Model
{
    protected $fillable = ['logistic_item_id', 'warehouse_id', 'lot_key', 'batch_no', 'expiry_date', 'serial_no', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'expiry_date' => 'date'];
    }

    public static function key(?string $batch, mixed $expiry, ?string $serial): string
    {
        $date = $expiry ? Carbon::parse($expiry)->toDateString() : '';

        return trim((string) $batch).'|'.$date.'|'.trim((string) $serial);
    }

    /**
     * @return BelongsTo<LogisticItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LogisticItem::class, 'logistic_item_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function label(): string
    {
        $parts = array_filter([
            $this->batch_no !== '' ? 'Batch '.$this->batch_no : null,
            $this->expiry_date ? 'ED '.$this->expiry_date->format('d/m/Y') : null,
            $this->serial_no !== '' ? 'SN '.$this->serial_no : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'Tanpa batch';
    }
}
