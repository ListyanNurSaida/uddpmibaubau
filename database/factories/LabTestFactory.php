<?php

namespace Database\Factories;

use App\Models\BloodUnit;
use App\Models\LabTest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LabTest>
 */
class LabTestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'blood_unit_id' => BloodUnit::factory(),
            'tested_at' => now(),
            'abo' => 'O',
            'rh' => 'POS',
            'status' => 'submitted',
        ];
    }
}
