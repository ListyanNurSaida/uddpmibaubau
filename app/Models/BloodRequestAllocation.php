<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kantong yang dialokasikan ke item permintaan, beserta status di rumah sakit
 * yang hanya diisi berdasarkan konfirmasi rumah sakit.
 *
 * @property int $id
 * @property int $blood_request_id
 * @property int $blood_request_item_id
 * @property int $blood_component_id
 * @property string $status reserved|dispatched|cancelled
 * @property string $compatibility
 * @property string|null $hospital_status
 * @property int|null $dispatch_id
 */
class BloodRequestAllocation extends Model
{
    protected $fillable = [
        'blood_request_id', 'blood_request_item_id', 'blood_component_id', 'status', 'compatibility', 'compatibility_method',
        'compatibility_note', 'group_override_reason', 'fefo_override_reason', 'reserved_by', 'reserved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reserved_at' => 'datetime',
            'hospital_status_at' => 'datetime',
            'return_received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BloodRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'blood_request_id');
    }

    /**
     * @return BelongsTo<BloodRequestItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BloodRequestItem::class, 'blood_request_item_id');
    }

    /**
     * @return BelongsTo<BloodComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(BloodComponent::class, 'blood_component_id');
    }

    /**
     * @return BelongsTo<BloodDispatch, $this>
     */
    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(BloodDispatch::class, 'dispatch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function hospitalStatusUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hospital_status_by');
    }
}
