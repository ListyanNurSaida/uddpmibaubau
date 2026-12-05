<?php

namespace App\Services\Attendance;

use App\Enums\ApprovalStatus;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekap absensi bulanan dan ringkasan harian.
 *
 * Definisi:
 * - Hari kerja = hari sesuai pengaturan, bukan hari libur, sampai KEMARIN
 *   (hari ini belum selesai sehingga tidak dihitung sebagai tanpa keterangan).
 * - Tanpa keterangan = hari kerja tanpa absen masuk dan tanpa izin/sakit/cuti/dinas yang disetujui.
 */
class AttendanceRecap
{
    /**
     * @param  array{work_unit_id?: int|string|null, search?: string|null}  $filters
     * @return array{period: array{start: string, end: string, working_days: int}, rows: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function monthly(Carbon $month, array $filters = []): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $lastCountedDay = Carbon::yesterday()->min($end);

        $workingDays = $this->workingDays($start, $lastCountedDay);

        $employees = Employee::query()
            ->with('workUnit:id,name')
            ->where('is_active', true)
            ->when($filters['work_unit_id'] ?? null, fn ($query, $value) => $query->where('work_unit_id', $value))
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$value}%")->orWhere('employee_number', 'like', "%{$value}%")))
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number', 'work_unit_id']);

        $attendances = Attendance::query()
            ->whereIn('employee_id', $employees->modelKeys())
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get(['employee_id', 'work_date', 'status', 'late_minutes', 'check_in_at'])
            ->groupBy('employee_id');

        $leaves = LeaveRequest::query()
            ->whereIn('employee_id', $employees->modelKeys())
            ->where('status', ApprovalStatus::Approved)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->get(['employee_id', 'type', 'start_date', 'end_date'])
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($attendances, $leaves, $workingDays): array {
            /** @var Collection<int, Attendance> $records */
            $records = $attendances->get($employee->id, collect());
            $attendedDates = $records->filter(fn (Attendance $attendance) => $attendance->check_in_at !== null)->map(fn (Attendance $attendance) => $attendance->work_date->toDateString());

            $leaveDays = array_fill_keys(array_map(fn (LeaveType $type) => $type->value, LeaveType::cases()), 0);
            $leaveDates = [];

            foreach ($leaves->get($employee->id, collect()) as $leave) {
                foreach ($workingDays as $day) {
                    if ($day >= $leave->start_date->toDateString() && $day <= $leave->end_date->toDateString() && ! $attendedDates->contains($day)) {
                        $leaveDays[$leave->type->value]++;
                        $leaveDates[$day] = true;
                    }
                }
            }

            $absent = collect($workingDays)->reject(fn (string $day) => $attendedDates->contains($day) || isset($leaveDates[$day]))->count();

            return [
                'employee_id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->name,
                'work_unit' => $employee->workUnit?->name,
                'present' => $attendedDates->count(),
                'late' => $records->where('status', AttendanceStatus::Late)->count(),
                'late_minutes' => (int) $records->sum('late_minutes'),
                'permission' => $leaveDays[LeaveType::Permission->value],
                'sick' => $leaveDays[LeaveType::Sick->value],
                'annual' => $leaveDays[LeaveType::Annual->value],
                'official_duty' => $leaveDays[LeaveType::OfficialDuty->value],
                'absent' => $absent,
            ];
        })->values();

        $totals = collect(['present', 'late', 'late_minutes', 'permission', 'sick', 'annual', 'official_duty', 'absent'])
            ->mapWithKeys(fn (string $key) => [$key => (int) $rows->sum($key)])
            ->all();

        return [
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'working_days' => count($workingDays)],
            'rows' => $rows->all(),
            'totals' => $totals,
        ];
    }

    /**
     * @return array{active_employees: int, checked_in: int, late: int, on_leave: int, not_checked_in: int, is_working_day: bool, holiday: string|null}
     */
    public function today(): array
    {
        $today = Carbon::today();
        $activeEmployees = Employee::query()->where('is_active', true)->count();

        $attendances = Attendance::query()->whereDate('work_date', $today)->whereNotNull('check_in_at');
        $checkedIn = (clone $attendances)->count();
        $late = (clone $attendances)->where('status', AttendanceStatus::Late)->count();

        $onLeave = LeaveRequest::query()
            ->where('status', ApprovalStatus::Approved)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->distinct('employee_id')
            ->count('employee_id');

        $holiday = Holiday::query()->whereDate('date', $today)->value('name');

        return [
            'active_employees' => $activeEmployees,
            'checked_in' => $checkedIn,
            'late' => $late,
            'on_leave' => $onLeave,
            'not_checked_in' => max(0, $activeEmployees - $checkedIn - $onLeave),
            'is_working_day' => $this->workingDays($today, $today) !== [],
            'holiday' => $holiday,
        ];
    }

    /**
     * @return list<string> tanggal Y-m-d
     */
    public function workingDays(Carbon $start, Carbon $end): array
    {
        if ($end->lessThan($start)) {
            return [];
        }

        $weekdays = AttendanceSetting::current()->working_days;
        $holidays = Holiday::query()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('date')->map->toDateString()->all();

        return collect(CarbonPeriod::create($start, $end))
            ->filter(fn ($day) => in_array($day->dayOfWeekIso, $weekdays, true) && ! in_array($day->toDateString(), $holidays, true))
            ->map(fn ($day) => $day->toDateString())
            ->values()
            ->all();
    }
}
