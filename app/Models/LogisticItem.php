<?php

namespace App\Models;

use Database\Factories\LogisticItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master barang logistik. Jumlah stok TIDAK disimpan di sini; saldo berasal
 * dari logistic_stock_lots yang hanya diubah oleh InventoryLedger.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $min_stock
 * @property string|null $max_stock
 * @property bool $track_batch
 * @property bool $track_expiry
 * @property bool $track_serial
 * @property bool $is_asset
 * @property bool $is_active
 */
class LogisticItem extends Model
{
    /** @use HasFactory<LogisticItemFactory> */
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'category_id', 'unit_id', 'brand', 'specification', 'min_stock', 'max_stock',
        'track_batch', 'track_expiry', 'track_serial', 'is_asset', 'default_warehouse_id', 'storage_note', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_stock' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'track_batch' => 'boolean',
            'track_expiry' => 'boolean',
            'track_serial' => 'boolean',
            'is_asset' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'unit_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    /**
     * @return HasMany<LogisticStockLot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(LogisticStockLot::class);
    }

    /**
     * @param  Builder<LogisticItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function unitName(): string
    {
        return $this->unit?->name ?? '';
    }
}
