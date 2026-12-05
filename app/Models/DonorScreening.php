<?php

namespace App\Models;

use Database\Factories\DonorScreeningFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $donor_id
 * @property Carbon $screened_at
 * @property string $category
 * @property int|null $hospital_id
 * @property string $location_type
 * @property string|null $location_name
 * @property list<array<string, mixed>>|null $answers
 * @property int $attention_count
 * @property string $decision
 * @property string|null $decision_reason
 * @property Carbon|null $deferred_until
 */
class DonorScreening extends Model
{
    /** @use HasFactory<DonorScreeningFactory> */
    use HasFactory;

    protected $fillable = [
        'donor_id', 'screened_at', 'category', 'hospital_id', 'replacement_reference', 'location_type', 'location_name',
        'answers', 'attention_count', 'decision', 'deferral_reason_code', 'decision_reason', 'deferred_until',
        'follow_up', 'deferral_acknowledged', 'screened_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'screened_at' => 'datetime',
            'deferred_until' => 'date',
            'answers' => 'array',
            'deferral_acknowledged' => 'boolean',
        ];
    }

    public function isEligible(): bool
    {
        return $this->decision === 'eligible';
    }

    /**
     * @return BelongsTo<Donor, $this>
     */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class)->withTrashed();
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
    public function screener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    /**
     * @return HasOne<Donation, $this>
     */
    public function donation(): HasOne
    {
        return $this->hasOne(Donation::class, 'screening_id');
    }
}
