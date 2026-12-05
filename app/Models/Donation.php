<?php

namespace App\Models;

use Database\Factories\DonationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Pengambilan darah. Tidak pernah dihapus; pembatalan memakai status
 * "voided" dengan alasan sehingga nomor kantong tidak dipakai ulang.
 *
 * @property int $id
 * @property string $donation_number
 * @property string $bag_number
 * @property int $donor_id
 * @property int $screening_id
 * @property string $category
 * @property int|null $volume_ml
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string $status
 * @property Carbon|null $voided_at
 */
class Donation extends Model
{
    /** @use HasFactory<DonationFactory> */
    use HasFactory;

    protected $fillable = [
        'donation_number', 'bag_number', 'donor_id', 'screening_id', 'category', 'bag_type_id', 'volume_ml',
        'started_at', 'ended_at', 'status', 'incomplete_reason', 'location_type', 'location_name',
        'collector_id', 'notes', 'recorded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    /**
     * @return BelongsTo<Donor, $this>
     */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class)->withTrashed();
    }

    /**
     * @return BelongsTo<DonorScreening, $this>
     */
    public function screening(): BelongsTo
    {
        return $this->belongsTo(DonorScreening::class);
    }

    /**
     * @return BelongsTo<ReferenceItem, $this>
     */
    public function bagType(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'bag_type_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'collector_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasOne<BloodUnit, $this>
     */
    public function bloodUnit(): HasOne
    {
        return $this->hasOne(BloodUnit::class);
    }

    /**
     * @return HasMany<DonationObservation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(DonationObservation::class)->orderBy('observed_at');
    }
}
