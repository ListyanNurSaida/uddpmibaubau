<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Employee;
use App\Models\WorkShift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Menentukan shift, tanggal kerja, dan keterlambatan berdasarkan waktu server.
 */
class WorkSchedule
{
    public function shiftFor(Employee $employee): ?WorkShift
    {
        if ($employee->work_shift_id === null) {
            return null;
        }

        return WorkShift::query()->where('is_active', true)->find($employee->work_shift_id);
    }

    /**
     * Tanggal kerja: untuk shift malam, absen setelah tengah malam (sebelum
     * jam pulang) masih dihitung sebagai tanggal kerja hari sebelumnya.
     */
    public function workDateFor(?WorkShift $shift, CarbonInterface $now): Carbon
    {
        $date = Carbon::instance($now)->startOfDay();

        if ($shift?->crossesMidnight() && $now->format('H:i:s') < $shift->end_time) {
            return $date->subDay();
        }

        return $date;
    }

    /**
     * @return array{status: AttendanceStatus, late_minutes: int}
     */
    public function lateness(?WorkShift $shift, Carbon $workDate, CarbonInterface $checkInAt): array
    {
        if ($shift === null) {
            return ['status' => AttendanceStatus::Present, 'late_minutes' => 0];
        }

        $scheduledStart = $workDate->copy()->setTimeFromTimeString($shift->start_time);
        $minutesLate = (int) floor($scheduledStart->diffInMinutes($checkInAt, false));

        if ($minutesLate > $shift->late_tolerance_minutes) {
            return ['status' => AttendanceStatus::Late, 'late_minutes' => min($minutesLate, 65535)];
        }

        return ['status' => AttendanceStatus::Present, 'late_minutes' => 0];
    }
}
