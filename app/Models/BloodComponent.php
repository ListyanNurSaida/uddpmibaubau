<?php

namespace App\Models;

use Database\Factories\BloodComponentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu kantong produk darah di stok. Status dan lokasi hanya berubah
 * melalui App\Services\Stock\StockLedger agar ledger selalu lengkap.
 *
 * @property int $id
 * @property string $component_number
 * @property int $blood_unit_id
 * @property int $component_type_id
 * @property string|null $abo
 * @property string|null $rh
 * @property int|null $volume_ml
 * @property Carbon $produced_at
 * @property Carbon $expires_at
 * @property int|null $storage_location_id
 * @property string $status
 */
class BloodComponent extends Model
{
    /** @use HasFactory<BloodComponentFactory> */
    use HasFactory;

    protected $fillable = [
        'component_number', 'blood_unit_id', 'component_type_id', 'abo', 'rh', 'volume_ml', 'produced_at', 'expires_at',
        'storage_location_id', 'produced_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'produced_at' => 'datetime',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isInStock(): bool
    {
        return in_array($this->status, config('stock.in_stock_statuses'), true);
    }

    public function bloodGroupLabel(): ?string
    {
        return $this->abo === null ? null : $this->abo.(config("stock.rh.{$this->rh}") ?? '');
    }

    /**
     * Kantong yang siap didistribusikan: rilis dan belum kedaluwarsa.
     *
     * @param  Builder<BloodComponent>  $query
     * @return Builder<BloodComponent>
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'released')->where('expires_at', '>', now());
    }

    /**
     * @param  Builder<BloodComponent>  $query
     * @return Builder<BloodComponent>
     */
    public function scopeInStock(Builder $query): Builder
    {
        return $query->whereIn('status', config('stock.in_stock_statuses'));
    }

    /**
     * @return BelongsTo<BloodUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'blood_unit_id');
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function componentType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'component_type_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'storage_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class)->withTrashed();
    }

    /**
     * @return HasMany<BloodMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(BloodMovement::class)->orderBy('id');
    }
}
