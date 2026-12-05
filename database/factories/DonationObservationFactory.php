<?php

namespace Database\Factories;

use App\Models\Donation;
use App\Models\DonationObservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DonationObservation>
 */
class DonationObservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donation_id' => Donation::factory(),
            'observed_at' => now(),
            'has_reaction' => false,
        ];
    }
}
