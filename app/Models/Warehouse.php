<?php

namespace App\Models;

use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gudang/lokasi penyimpanan logistik.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'location', 'responsible_user_id', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /**
     * @param  Builder<Warehouse>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Stock opname yang sedang berjalan membekukan transaksi gudang ini.
     */
    public function activeOpname(): ?LogisticDocument
    {
        return LogisticDocument::query()->where('type', 'opname')->where('warehouse_id', $this->id)
            ->whereIn('status', ['counting', 'submitted'])->first();
    }
}
