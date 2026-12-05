<?php

namespace Database\Factories;

use App\Models\Hospital;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hospital>
 */
class HospitalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('RS-###')),
            'name' => 'RS '.fake()->unique()->lastName(),
            'facility_type' => 'hospital',
            'class' => 'C',
            'ownership' => 'government',
            'city' => 'Kota Baubau',
            'province' => 'Sulawesi Tenggara',
            'phone' => fake()->numerify('0402######'),
            'is_active' => true,
        ];
    }
}
