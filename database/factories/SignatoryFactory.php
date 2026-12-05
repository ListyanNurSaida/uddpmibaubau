<?php

namespace Database\Factories;

use App\Models\Signatory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signatory>
 */
class SignatoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'position_title' => 'Kepala UDD',
            'document_types' => ['letter', 'report'],
            'is_active' => true,
        ];
    }
}
