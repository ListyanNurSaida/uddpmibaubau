<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceCorrection>
 */
class AttendanceCorrectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'work_date' => now()->subDay()->toDateString(),
            'requested_check_in' => '08:00:00',
            'requested_check_out' => '16:00:00',
            'reason' => 'Lupa absen',
            'status' => ApprovalStatus::Pending,
        ];
    }
}
