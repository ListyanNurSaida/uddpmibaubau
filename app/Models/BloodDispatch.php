<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Serah terima (surat jalan) kantong ke rumah sakit.
 *
 * @property int $id
 * @property string $dispatch_number
 * @property Carbon $dispatched_at
 */
class BloodDispatch extends Model
{
    protected $fillable = ['dispatch_number', 'blood_request_id', 'hospital_id', 'dispatched_at', 'dispatched_by', 'received_by_name', 'transport_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dispatched_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<BloodRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'blood_request_id');
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /**
     * @return HasMany<BloodRequestAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(BloodRequestAllocation::class, 'dispatch_id');
    }
}
