<?php

namespace Database\Factories;

use App\Models\ReferenceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferenceItem>
 */
class ReferenceItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'activity-categories',
            'code' => strtoupper(fake()->unique()->bothify('??##')),
            'name' => ucwords(fake()->unique()->words(2, true)),
            'attributes' => null,
            'sort_order' => 0,
            'is_active' => true,
            'is_system' => false,
        ];
    }
}
