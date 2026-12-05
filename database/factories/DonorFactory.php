<?php

namespace Database\Factories;

use App\Models\Donor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Donor>
 */
class DonorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donor_number' => 'PD'.fake()->unique()->numerify('########'),
            'identity_type' => 'nik',
            'identity_number' => fake()->unique()->numerify('7472############'),
            'name' => fake()->name(),
            'gender' => fake()->randomElement(['L', 'P']),
            'birth_place' => 'Baubau',
            'birth_date' => fake()->dateTimeBetween('-55 years', '-18 years')->format('Y-m-d'),
            'blood_group' => fake()->randomElement(['A', 'B', 'AB', 'O']),
            'rhesus' => 'POS',
            'phone' => fake()->unique()->numerify('0812########'),
            'city' => 'Kota Baubau',
            'default_category' => 'voluntary',
            'is_active' => true,
        ];
    }

    public function withoutIdentity(): static
    {
        return $this->state(['identity_type' => null, 'identity_number' => null]);
    }
}
