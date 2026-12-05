<?php

namespace App\Actions\Collection;

use App\Models\Donation;
use App\Models\DonationObservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

class RecordObservation
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Donation $donation, array $data, User $actor): DonationObservation
    {
        if ($donation->isVoided()) {
            throw ValidationException::withMessages(['has_reaction' => 'Donasi yang dibatalkan tidak dapat diberi observasi baru.']);
        }

        $hasReaction = (bool) $data['has_reaction'];

        $observation = $donation->observations()->create([
            'observed_at' => $data['observed_at'] ?? now(),
            'has_reaction' => $hasReaction,
            'reactions' => $hasReaction ? array_values($data['reactions']) : null,
            'other_reaction' => $hasReaction ? ($data['other_reaction'] ?? null) : null,
            'onset' => $hasReaction ? $data['onset'] : null,
            'severity' => $hasReaction ? $data['severity'] : null,
            'actions_taken' => $hasReaction ? $data['actions_taken'] : null,
            'outcome' => $hasReaction ? $data['outcome'] : null,
            'follow_up' => $data['follow_up'] ?? null,
            'notes' => $data['notes'] ?? null,
            'observed_by' => $actor->id,
        ]);

        $this->auditLogger->log('donation_observations.recorded', $observation, newValues: [
            'donation_number' => $donation->donation_number,
            'has_reaction' => $hasReaction,
            'severity' => $observation->severity,
        ]);

        return $observation;
    }
}
