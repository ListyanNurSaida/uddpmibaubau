<?php

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Attendance\AttendanceRecap;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // Minggu 8 November 2026: hari kerja terhitung Senin 2 – Sabtu 7 (s.d. kemarin).
    Carbon::setTestNow(Carbon::parse('2026-11-08 10:00:00'));
    AttendanceSetting::current()->update(['working_days' => [1, 2, 3, 4, 5, 6]]);
});

afterEach(fn () => Carbon::setTestNow());

test('today is not counted as absent before the day ends', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-03 09:00:00'));
    Employee::factory()->create();

    $row = app(AttendanceRecap::class)->monthly(Carbon::parse('2026-11-01'))['rows'][0];

    expect($row['absent'])->toBe(1);
});

test('monthly recap counts presence, lateness, leave, holidays and absence', function () {
    $employee = Employee::factory()->create();
    Holiday::query()->create(['date' => '2026-11-06', 'name' => 'Libur uji']);

    Attendance::factory()->create(['employee_id' => $employee->id, 'work_date' => '2026-11-02']);
    Attendance::factory()->create(['employee_id' => $employee->id, 'work_date' => '2026-11-03', 'status' => AttendanceStatus::Late, 'late_minutes' => 25]);
    LeaveRequest::factory()->approved()->create(['employee_id' => $employee->id, 'type' => LeaveType::Sick, 'start_date' => '2026-11-04', 'end_date' => '2026-11-05']);
    LeaveRequest::factory()->create(['employee_id' => $employee->id, 'type' => LeaveType::Annual, 'start_date' => '2026-11-07', 'end_date' => '2026-11-07']);

    $recap = app(AttendanceRecap::class)->monthly(Carbon::parse('2026-11-01'));
    $row = $recap['rows'][0];

    expect($recap['period']['working_days'])->toBe(5)
        ->and($row['present'])->toBe(2)
        ->and($row['late'])->toBe(1)
        ->and($row['late_minutes'])->toBe(25)
        ->and($row['sick'])->toBe(2)
        ->and($row['annual'])->toBe(0)
        ->and($row['absent'])->toBe(1);
});

test('the recap page and export require permission', function () {
    $this->actingAs(User::factory()->create())->get(route('attendance.recap'))->assertForbidden();
    $this->actingAs(User::factory()->withPermissions('attendance.view')->create())->get(route('attendance.recap.export'))->assertForbidden();
});

test('export follows the same filters as the page and is audited', function () {
    $unit = Employee::factory()->create(['name' => 'Pegawai Unit A'])->work_unit_id;
    Employee::factory()->create(['name' => 'Pegawai Unit B']);

    $response = $this->actingAs(User::factory()->withPermissions('attendance.view', 'attendance.export')->create())
        ->get(route('attendance.recap.export', ['month' => '2026-11', 'work_unit_id' => $unit]));

    $response->assertOk()->assertDownload('rekap-absensi-2026-11.csv');
    $content = $response->streamedContent();

    expect($content)->toContain('Pegawai Unit A')->not->toContain('Pegawai Unit B')
        ->and(AuditLog::query()->where('event', 'attendance.exported')->exists())->toBeTrue();
});

test('attendance settings can be updated only with permission and are audited', function () {
    $payload = ['verification_mode' => 'photo', 'max_gps_accuracy_m' => 80, 'working_days' => [1, 2, 3, 4, 5], 'max_photo_kb' => 1024];

    $this->actingAs(User::factory()->withPermissions('attendance-settings.view')->create())
        ->put(route('attendance.settings.update'), $payload)
        ->assertForbidden();

    $this->actingAs(User::factory()->withPermissions('attendance-settings.update')->create())
        ->put(route('attendance.settings.update'), $payload)
        ->assertSessionHasNoErrors();

    expect(AttendanceSetting::current()->verification_mode->value)->toBe('photo')
        ->and(AuditLog::query()->where('event', 'attendance_settings.updated')->exists())->toBeTrue();
});

test('work locations and shifts are validated', function () {
    $admin = User::factory()->withPermissions('attendance-settings.update')->create();

    $this->actingAs($admin)->post(route('attendance.settings.locations.store'), ['name' => 'Markas', 'latitude' => 120, 'longitude' => 122.6, 'radius_m' => 5])
        ->assertSessionHasErrors(['latitude', 'radius_m']);

    $this->actingAs($admin)->post(route('attendance.settings.shifts.store'), ['name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '08:00', 'late_tolerance_minutes' => 10])
        ->assertSessionHasErrors('end_time');
});

test('the today summary counts checked in, late and on leave employees', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-06 10:00:00'));
    [$a, $b, $c] = Employee::factory()->count(3)->create();
    Attendance::factory()->create(['employee_id' => $a->id, 'work_date' => '2026-11-06', 'status' => AttendanceStatus::Late, 'late_minutes' => 20]);
    LeaveRequest::factory()->approved()->create(['employee_id' => $b->id, 'start_date' => '2026-11-06', 'end_date' => '2026-11-06']);

    expect(app(AttendanceRecap::class)->today())->toMatchArray([
        'active_employees' => 3, 'checked_in' => 1, 'late' => 1, 'on_leave' => 1, 'not_checked_in' => 1, 'is_working_day' => true,
    ]);
});
