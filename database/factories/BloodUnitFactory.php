<?php

namespace Database\Factories;

use App\Models\BloodUnit;
use App\Models\Donation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BloodUnit>
 */
class BloodUnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donation_id' => Donation::factory(),
            'bag_number' => fn (array $attributes) => Donation::query()->find($attributes['donation_id'])->bag_number,
            'collected_at' => now()->subHours(2),
        ];
    }

    /**
     * Kantong dengan hasil lab tervalidasi lulus.
     */
    public function passed(string $abo = 'O', string $rh = 'POS'): static
    {
        return $this->afterCreating(fn (BloodUnit $unit) => $unit->forceFill(['lab_status' => 'pass', 'abo' => $abo, 'rh' => $rh])->save());
    }
}
