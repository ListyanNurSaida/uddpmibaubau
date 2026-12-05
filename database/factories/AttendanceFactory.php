<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = Carbon::today();

        return [
            'employee_id' => Employee::factory(),
            'work_date' => $date->toDateString(),
            'status' => AttendanceStatus::Present,
            'late_minutes' => 0,
            'check_in_at' => $date->copy()->setTime(7, 55),
            'check_out_at' => $date->copy()->setTime(16, 5),
            'source' => 'self',
        ];
    }
}
