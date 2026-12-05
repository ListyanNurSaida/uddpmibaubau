<?php

namespace Database\Factories;

use App\Models\LogisticItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogisticItem>
 */
class LogisticItemFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => 'BRG'.fake()->unique()->numerify('#####'), 'name' => ucfirst(fake()->unique()->words(2, true)), 'min_stock' => 0, 'is_active' => true];
    }

    public function batched(): static
    {
        return $this->state(['track_batch' => true, 'track_expiry' => true]);
    }
}
