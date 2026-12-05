<?php

namespace App\Actions\Attendance;

use App\Enums\ApprovalStatus;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\User;
use App\Services\Attendance\WorkSchedule;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyetujui atau menolak koreksi absensi. Persetujuan memperbarui/membuat
 * data absensi dan menyimpan nilai asli untuk jejak audit.
 */
class ApplyAttendanceCorrection
{
    use ReviewRequest;

    public function __construct(
        protected WorkSchedule $schedule,
        protected AuditLogger $auditLogger,
    ) {}

    public function approve(User $reviewer, AttendanceCorrection $correction, ?string $note = null): Attendance
    {
        $correction->loadMissing('employee');
        $this->ensureReviewable($reviewer, $correction);

        return DB::transaction(function () use ($reviewer, $correction, $note): Attendance {
            $workDate = Carbon::parse($correction->work_date->toDateString());
            $attendance = Attendance::query()
                ->where('employee_id', $correction->employee_id)
                ->whereDate('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            $before = $attendance?->only(['check_in_at', 'check_out_at', 'status', 'late_minutes']);
            $shift = $attendance?->workShift ?? $this->schedule->shiftFor($correction->employee);

            $checkIn = $correction->requested_check_in
                ? $workDate->copy()->setTimeFromTimeString($correction->requested_check_in)
                : $attendance?->check_in_at;

            $checkOut = $correction->requested_check_out
                ? $workDate->copy()->setTimeFromTimeString($correction->requested_check_out)
                : $attendance?->check_out_at;

            if ($checkIn !== null && $checkOut !== null && $checkOut->lessThanOrEqualTo($checkIn)) {
                $checkOut = $checkOut->copy()->addDay();
            }

            $lateness = $checkIn !== null
                ? $this->schedule->lateness($shift, $workDate, $checkIn)
                : ['status' => $attendance?->status, 'late_minutes' => $attendance?->late_minutes ?? 0];

            $attributes = [
                'check_in_at' => $checkIn,
                'check_out_at' => $checkOut,
                'status' => $lateness['status'] ?? AttendanceStatus::Present,
                'late_minutes' => $lateness['late_minutes'],
                'source' => 'correction',
                'notes' => 'Koreksi #'.$correction->id,
            ];

            if ($attendance === null) {
                $attendance = Attendance::query()->create([
                    'employee_id' => $correction->employee_id,
                    'work_date' => $workDate->toDateString(),
                    'work_shift_id' => $shift?->id,
                    ...$attributes,
                ]);
            } else {
                $attendance->update($attributes);
            }

            $correction->update([
                'attendance_id' => $attendance->id,
                'original_check_in_at' => $before['check_in_at'] ?? null,
                'original_check_out_at' => $before['check_out_at'] ?? null,
                'status' => ApprovalStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $this->auditLogger->log(
                'attendance.corrected',
                $attendance,
                oldValues: $before ?? [],
                newValues: $attendance->only(['check_in_at', 'check_out_at', 'status', 'late_minutes']),
                metadata: ['correction_id' => $correction->id],
                reason: $correction->reason,
            );

            return $attendance;
        });
    }

    public function reject(User $reviewer, AttendanceCorrection $correction, string $note): void
    {
        $correction->loadMissing('employee');
        $this->ensureReviewable($reviewer, $correction);

        $correction->update([
            'status' => ApprovalStatus::Rejected,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        $this->auditLogger->log('attendance.correction_rejected', $correction, reason: $note);
    }
}
