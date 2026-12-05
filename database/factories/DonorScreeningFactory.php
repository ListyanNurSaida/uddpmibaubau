<?php

namespace Database\Factories;

use App\Models\Donor;
use App\Models\DonorScreening;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DonorScreening>
 */
class DonorScreeningFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donor_id' => Donor::factory(),
            'screened_at' => now(),
            'category' => 'voluntary',
            'location_type' => 'in_house',
            'answers' => [],
            'attention_count' => 0,
            'decision' => 'eligible',
        ];
    }

    public function deferred(string $until = '+30 days'): static
    {
        return $this->state([
            'decision' => 'temporarily_deferred',
            'decision_reason' => 'Ditunda oleh petugas',
            'follow_up' => 'Kembali setelah masa tunda',
            'deferred_until' => now()->modify($until)->toDateString(),
        ]);
    }
}
