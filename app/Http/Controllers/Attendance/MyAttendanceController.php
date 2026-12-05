<?php

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\RecordAttendance;
use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RecordAttendanceRequest;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\WorkLocation;
use App\Services\Attendance\WorkSchedule;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman absen mandiri pegawai: absen masuk/pulang dan riwayat sendiri.
 */
class MyAttendanceController extends Controller
{
    public function index(Request $request, WorkSchedule $schedule, RecordAttendance $recorder): Response
    {
        Gate::authorize('attendance-self.create');

        $employee = $request->user()->employee;
        $setting = AttendanceSetting::current();
        $now = Carbon::now();

        if ($employee === null || ! $employee->is_active) {
            return Inertia::render('attendance/my', ['employee' => null, 'serverTime' => $now->toIso8601String()]);
        }

        $shift = $schedule->shiftFor($employee);
        $workDate = $schedule->workDateFor($shift, $now);
        $today = Attendance::query()->with('evidences:id,attendance_id,type')->where('employee_id', $employee->id)->whereDate('work_date', $workDate)->first();
        $open = $recorder->openAttendance($employee, $now);

        $history = TableQuery::fromRequest($request, sortable: ['work_date'], defaultSort: 'work_date')
            ->apply(Attendance::query()->with(['workShift:id,name', 'evidences:id,attendance_id,type'])->where('employee_id', $employee->id));

        $locations = $employee->work_location_id
            ? WorkLocation::query()->active()->whereKey($employee->work_location_id)->get(['id', 'name', 'latitude', 'longitude', 'radius_m'])
            : WorkLocation::query()->active()->get(['id', 'name', 'latitude', 'longitude', 'radius_m']);

        return Inertia::render('attendance/my', [
            'employee' => ['id' => $employee->id, 'name' => $employee->name],
            'serverTime' => $now->toIso8601String(),
            'timezone' => config('app.timezone'),
            'setting' => [
                'mode' => $setting->verification_mode->value,
                'mode_label' => $setting->verification_mode->label(),
                'requires_location' => $setting->verification_mode->requiresLocation(),
                'requires_photo' => $setting->verification_mode->requiresPhoto(),
                'max_gps_accuracy_m' => $setting->max_gps_accuracy_m,
                'max_photo_kb' => $setting->max_photo_kb,
            ],
            'shift' => $shift?->only(['id', 'name', 'start_time', 'end_time', 'late_tolerance_minutes']),
            'workDate' => $workDate->toDateString(),
            'holiday' => Holiday::query()->whereDate('date', $workDate)->value('name'),
            'leave' => LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->where('status', ApprovalStatus::Approved)
                ->whereDate('start_date', '<=', $workDate)
                ->whereDate('end_date', '>=', $workDate)
                ->first()?->type->label(),
            'today' => $today ? $this->present($today) : null,
            'canCheckIn' => $today === null,
            'canCheckOut' => $open !== null,
            'locations' => $locations,
            'history' => $history->through(fn (Attendance $attendance) => $this->present($attendance)),
            'query' => $request->only(['page', 'per_page']),
        ]);
    }

    public function checkIn(RecordAttendanceRequest $request, RecordAttendance $recorder): RedirectResponse
    {
        $attendance = $recorder->checkIn($request, $this->employeeOf($request), $request->position(), $request->file('photo'));

        $message = $attendance->late_minutes > 0
            ? "Absen masuk tercatat pukul {$attendance->check_in_at->format('H:i')} (terlambat {$attendance->late_minutes} menit)."
            : "Absen masuk tercatat pukul {$attendance->check_in_at->format('H:i')}.";

        return back()->with('success', $message);
    }

    public function checkOut(RecordAttendanceRequest $request, RecordAttendance $recorder): RedirectResponse
    {
        $attendance = $recorder->checkOut($request, $this->employeeOf($request), $request->position(), $request->file('photo'));

        return back()->with('success', "Absen pulang tercatat pukul {$attendance->check_out_at->format('H:i')}.");
    }

    protected function employeeOf(Request $request): Employee
    {
        $employee = $request->user()->employee;
        abort_if($employee === null || ! $employee->is_active, 403, 'Akun Anda belum terhubung dengan data pegawai aktif.');

        return $employee;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Attendance $attendance): array
    {
        $evidence = $attendance->evidences->keyBy('type');

        return [
            'id' => $attendance->id,
            'work_date' => $attendance->work_date->toDateString(),
            'shift' => $attendance->workShift?->name,
            'status' => $attendance->status->value,
            'status_label' => $attendance->status->label(),
            'late_minutes' => $attendance->late_minutes,
            'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            'check_out_at' => $attendance->check_out_at?->toIso8601String(),
            'check_in_distance_m' => $attendance->check_in_distance_m,
            'check_out_distance_m' => $attendance->check_out_distance_m,
            'source' => $attendance->source,
            'check_in_photo_url' => $evidence->has('check_in') ? route('attendance.evidence.show', $evidence['check_in']->id) : null,
            'check_out_photo_url' => $evidence->has('check_out') ? route('attendance.evidence.show', $evidence['check_out']->id) : null,
        ];
    }
}
