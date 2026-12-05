<?php

namespace Database\Factories;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'GD'.fake()->unique()->numerify('###'), 'name' => 'Gudang '.fake()->unique()->word(), 'is_active' => true];
    }
}
