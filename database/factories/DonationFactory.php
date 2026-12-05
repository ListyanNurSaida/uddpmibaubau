<?php

namespace Database\Factories;

use App\Models\Donation;
use App\Models\DonorScreening;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donation_number' => 'DN'.fake()->unique()->numerify('##########'),
            'bag_number' => 'KB'.fake()->unique()->numerify('#########'),
            'screening_id' => DonorScreening::factory(),
            'donor_id' => fn (array $attributes) => DonorScreening::query()->find($attributes['screening_id'])->donor_id,
            'category' => 'voluntary',
            'volume_ml' => 350,
            'started_at' => now()->subMinutes(15),
            'ended_at' => now()->subMinutes(5),
            'status' => 'completed',
            'location_type' => 'in_house',
        ];
    }
}
