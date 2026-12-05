<?php

namespace App\Actions\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Services\Attendance\AttendanceVerifier;
use App\Services\Attendance\WorkSchedule;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Absen masuk dan pulang. Waktu selalu diambil dari jam server.
 */
class RecordAttendance
{
    public const EVIDENCE_DISK = 'local';

    public function __construct(
        protected AttendanceVerifier $verifier,
        protected WorkSchedule $schedule,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{latitude?: mixed, longitude?: mixed, accuracy?: mixed}  $position
     */
    public function checkIn(Request $request, Employee $employee, array $position, ?UploadedFile $photo): Attendance
    {
        $setting = AttendanceSetting::current();
        $now = Carbon::now();
        $shift = $this->schedule->shiftFor($employee);
        $workDate = $this->schedule->workDateFor($shift, $now);

        if (Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $workDate)->exists()) {
            throw ValidationException::withMessages(['attendance' => 'Anda sudah absen masuk untuk tanggal kerja ini.']);
        }

        $verified = $this->verifier->verify($setting, $employee, $position, $photo);
        $lateness = $this->schedule->lateness($shift, $workDate, $now);

        try {
            return DB::transaction(function () use ($request, $employee, $setting, $now, $shift, $workDate, $verified, $lateness): Attendance {
                $attendance = Attendance::query()->create([
                    'employee_id' => $employee->id,
                    'work_date' => $workDate->toDateString(),
                    'work_shift_id' => $shift?->id,
                    'status' => $lateness['status'],
                    'late_minutes' => $lateness['late_minutes'],
                    ...$this->stamp('check_in', $request, $now, $setting->verification_mode->value, $verified),
                ]);

                $this->storeEvidence($attendance, 'check_in', $verified['photo']);
                $this->auditLogger->log('attendance.checked_in', $attendance, metadata: ['distance_m' => $verified['distance_m'], 'mode' => $setting->verification_mode->value]);

                return $attendance;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['attendance' => 'Anda sudah absen masuk untuk tanggal kerja ini.']);
        }
    }

    /**
     * @param  array{latitude?: mixed, longitude?: mixed, accuracy?: mixed}  $position
     */
    public function checkOut(Request $request, Employee $employee, array $position, ?UploadedFile $photo): Attendance
    {
        $setting = AttendanceSetting::current();
        $now = Carbon::now();

        $attendance = $this->openAttendance($employee, $now);

        if ($attendance === null) {
            throw ValidationException::withMessages(['attendance' => 'Belum ada absen masuk yang dapat ditutup. Ajukan koreksi bila Anda lupa absen masuk.']);
        }

        $verified = $this->verifier->verify($setting, $employee, $position, $photo);

        return DB::transaction(function () use ($request, $attendance, $setting, $now, $verified): Attendance {
            $locked = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);

            if ($locked->check_out_at !== null) {
                throw ValidationException::withMessages(['attendance' => 'Anda sudah absen pulang.']);
            }

            $locked->update($this->stamp('check_out', $request, $now, $setting->verification_mode->value, $verified));
            $this->storeEvidence($locked, 'check_out', $verified['photo']);
            $this->auditLogger->log('attendance.checked_out', $locked, metadata: ['distance_m' => $verified['distance_m'], 'mode' => $setting->verification_mode->value]);

            return $locked;
        });
    }

    /**
     * Absen masuk terakhir yang belum ditutup (maksimal 20 jam lalu, untuk shift malam).
     */
    public function openAttendance(Employee $employee, Carbon $now): ?Attendance
    {
        return Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->where('check_in_at', '>=', $now->copy()->subHours(20))
            ->latest('check_in_at')
            ->first();
    }

    /**
     * @param  array{location_id: int|null, distance_m: int|null, latitude: float|null, longitude: float|null, accuracy_m: int|null}  $verified
     * @return array<string, mixed>
     */
    protected function stamp(string $prefix, Request $request, Carbon $now, string $mode, array $verified): array
    {
        return [
            "{$prefix}_at" => $now,
            "{$prefix}_latitude" => $verified['latitude'],
            "{$prefix}_longitude" => $verified['longitude'],
            "{$prefix}_accuracy_m" => $verified['accuracy_m'],
            "{$prefix}_distance_m" => $verified['distance_m'],
            "{$prefix}_location_id" => $verified['location_id'],
            "{$prefix}_mode" => $mode,
            "{$prefix}_ip" => $request->ip(),
            "{$prefix}_user_agent" => Str::limit((string) $request->userAgent(), 500, ''),
        ];
    }

    protected function storeEvidence(Attendance $attendance, string $type, ?UploadedFile $photo): void
    {
        if ($photo === null) {
            return;
        }

        $extension = $photo->guessExtension() ?: 'jpg';
        $path = $photo->storeAs(
            'attendance/'.$attendance->work_date->format('Y/m'),
            Str::uuid()->toString().'.'.$extension,
            self::EVIDENCE_DISK,
        );

        DB::afterRollBack(fn () => Storage::disk(self::EVIDENCE_DISK)->delete($path));

        $attendance->evidences()->create([
            'type' => $type,
            'disk' => self::EVIDENCE_DISK,
            'path' => $path,
            'mime_type' => $photo->getMimeType() ?: 'image/jpeg',
            'size_bytes' => $photo->getSize(),
            'sha256' => hash_file('sha256', $photo->getRealPath()),
        ]);
    }
}
