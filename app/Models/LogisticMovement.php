<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Baris kartu stok: append-only. Koreksi hanya melalui reversal.
 *
 * @property int $id
 * @property int $logistic_document_id
 * @property int|null $logistic_document_line_id
 * @property int $logistic_item_id
 * @property int $warehouse_id
 * @property int $logistic_stock_lot_id
 * @property string $type
 * @property string $quantity
 * @property string|null $unit_cost
 * @property int|null $reversal_of_id
 * @property Carbon $occurred_at
 */
class LogisticMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'logistic_document_id', 'logistic_document_line_id', 'logistic_item_id', 'warehouse_id', 'logistic_stock_lot_id', 'type',
        'quantity', 'unit_cost', 'reversal_of_id', 'note', 'user_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Kartu stok tidak dapat diubah. Gunakan reversal.'));
        static::deleting(fn () => throw new LogicException('Kartu stok tidak dapat dihapus. Gunakan reversal.'));
    }

    /**
     * @return BelongsTo<LogisticDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LogisticDocument::class, 'logistic_document_id');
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

    /**
     * @return BelongsTo<LogisticStockLot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(LogisticStockLot::class, 'logistic_stock_lot_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
