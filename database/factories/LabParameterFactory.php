<?php

namespace Database\Factories;

use App\Models\LabParameter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Parameter contoh untuk pengujian; bukan konfigurasi SOP.
 *
 * @extends Factory<LabParameter>
 */
class LabParameterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('UJI-###??')),
            'name' => 'Uji contoh '.fake()->word(),
            'result_type' => 'select',
            'options' => ['ok' => 'Memenuhi', 'nok' => 'Tidak memenuhi'],
            'pass_values' => ['ok'],
            'required_for_release' => true,
            'is_active' => true,
        ];
    }
}
