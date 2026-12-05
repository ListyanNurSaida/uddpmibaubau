<?php

namespace App\Models;

use Database\Factories\DonationObservationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $donation_id
 * @property bool $has_reaction
 * @property list<string>|null $reactions
 * @property string|null $severity
 */
class DonationObservation extends Model
{
    /** @use HasFactory<DonationObservationFactory> */
    use HasFactory;

    protected $fillable = [
        'donation_id', 'observed_at', 'has_reaction', 'reactions', 'other_reaction', 'onset', 'severity',
        'actions_taken', 'outcome', 'follow_up', 'notes', 'observed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'observed_at' => 'datetime',
            'has_reaction' => 'boolean',
            'reactions' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Donation, $this>
     */
    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function observer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observed_by');
    }
}
