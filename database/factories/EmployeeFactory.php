<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_number' => fake()->unique()->numerify('PG-######'),
            'name' => fake()->name(),
            'gender' => fake()->randomElement(['L', 'P']),
            'birth_place' => fake()->city(),
            'birth_date' => fake()->dateTimeBetween('-55 years', '-20 years')->format('Y-m-d'),
            'phone' => fake()->numerify('08##########'),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'work_unit_id' => WorkUnit::factory(),
            'position_id' => Position::factory(),
            'employment_status_id' => EmploymentStatus::factory(),
            'joined_at' => fake()->dateTimeBetween('-10 years')->format('Y-m-d'),
            'is_active' => true,
        ];
    }

    public function withUser(): static
    {
        return $this->afterCreating(function (Employee $employee): void {
            $user = User::factory()->create([
                'name' => $employee->name,
                'email' => $employee->email ?? fake()->unique()->safeEmail(),
            ]);

            $employee->user()->associate($user)->save();
        });
    }
}
