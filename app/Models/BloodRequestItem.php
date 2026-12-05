<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $blood_request_id
 * @property int $component_type_id
 * @property string|null $abo
 * @property string|null $rh
 * @property int $quantity
 * @property int $dispatched_quantity
 */
class BloodRequestItem extends Model
{
    protected $fillable = ['component_type_id', 'abo', 'rh', 'quantity', 'notes'];

    public function bloodGroupLabel(): string
    {
        return $this->abo === null ? 'Belum diketahui' : $this->abo.(config("stock.rh.{$this->rh}") ?? '');
    }

    public function activeAllocationCount(): int
    {
        return $this->allocations()->whereIn('status', ['reserved', 'dispatched'])->count();
    }

    /**
     * @return BelongsTo<BloodRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'blood_request_id');
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function componentType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'component_type_id')->withTrashed();
    }

    /**
     * @return HasMany<BloodRequestAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(BloodRequestAllocation::class);
    }
}
