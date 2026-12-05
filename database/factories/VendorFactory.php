<?php

namespace Database\Factories;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'V'.fake()->unique()->numerify('####'), 'name' => 'CV '.fake()->unique()->company(), 'is_active' => true];
    }
}
