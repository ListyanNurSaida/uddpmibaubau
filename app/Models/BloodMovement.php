<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Baris ledger stok darah. Tidak dapat diubah atau dihapus.
 *
 * @property int $id
 * @property int $blood_component_id
 * @property string $type
 * @property int $quantity
 */
class BloodMovement extends Model
{
    protected $fillable = [
        'blood_component_id', 'type', 'quantity', 'from_status', 'to_status', 'from_location_id', 'to_location_id',
        'component_type_id', 'abo', 'rh', 'hospital_id', 'reference', 'reason', 'evidence_path', 'performed_by', 'approved_by', 'occurred_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger stok tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Ledger stok tidak dapat dihapus.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<BloodComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(BloodComponent::class, 'blood_component_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'from_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'to_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function componentType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'component_type_id')->withTrashed();
    }
}
