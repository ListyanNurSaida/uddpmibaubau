<?php

namespace Database\Factories;

use App\Models\WorkLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkLocation>
 */
class WorkLocationFactory extends Factory
{
    /**
     * Koordinat acuan fiktif di sekitar Kota Baubau untuk pengujian.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Lokasi '.fake()->unique()->word(),
            'address' => null,
            'latitude' => -5.4700000,
            'longitude' => 122.6000000,
            'radius_m' => 100,
            'is_active' => true,
        ];
    }
}
