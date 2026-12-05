<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVerificationMode;
use App\Models\Attendance;
use App\Models\AttendanceEvidence;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkShift;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * Koordinat acuan lokasi uji: -5.4700000, 122.6000000 (radius 100 m).
 * Pergeseran 0.0005° lintang ≈ 55 m; 0.002° ≈ 222 m.
 */
beforeEach(function () {
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2026-11-30 07:55:00'));

    $this->location = WorkLocation::factory()->create(['name' => 'Markas UDD']);
    $this->shift = WorkShift::factory()->create(['start_time' => '08:00:00', 'end_time' => '16:00:00', 'late_tolerance_minutes' => 15]);
    $this->employee = Employee::factory()->withUser()->create(['work_shift_id' => $this->shift->id]);
    $this->user = grantPermissions($this->employee->user, 'attendance-self.create');
});

afterEach(fn () => Carbon::setTestNow());

function useMode(AttendanceVerificationMode $mode): void
{
    AttendanceSetting::current()->update(['verification_mode' => $mode, 'max_gps_accuracy_m' => 50]);
}

function inside(array $overrides = []): array
{
    return ['latitude' => -5.4705, 'longitude' => 122.6, 'accuracy' => 12, ...$overrides];
}

function photo(): UploadedFile
{
    return UploadedFile::fake()->image('absen.jpg', 640, 480);
}

test('location mode accepts a position inside the radius and stores distance', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside())->assertSessionHasNoErrors();

    $attendance = Attendance::query()->sole();

    expect($attendance->check_in_location_id)->toBe($this->location->id)
        ->and($attendance->check_in_distance_m)->toBeBetween(50, 60)
        ->and($attendance->check_in_accuracy_m)->toBe(12)
        ->and($attendance->evidences)->toBeEmpty();
});

test('location mode rejects a position outside the radius', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)
        ->post(route('attendance.check-in'), inside(['latitude' => -5.472]))
        ->assertSessionHasErrors('location');

    expect(Attendance::query()->count())->toBe(0);
});

test('location mode rejects requests when GPS is unavailable or permission is denied', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)
        ->post(route('attendance.check-in'), ['latitude' => null, 'longitude' => null])
        ->assertSessionHasErrors(['location' => 'Lokasi tidak tersedia. Aktifkan GPS dan izinkan akses lokasi pada browser, lalu coba lagi.']);

    expect(Attendance::query()->count())->toBe(0);
});

test('location mode rejects positions with poor accuracy', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)
        ->post(route('attendance.check-in'), inside(['accuracy' => 300]))
        ->assertSessionHasErrors('location');
});

test('employees assigned to a location can only check in there', function () {
    useMode(AttendanceVerificationMode::Location);
    $branch = WorkLocation::factory()->create(['name' => 'Gerai Donor', 'latitude' => -5.50, 'longitude' => 122.62]);
    $this->employee->update(['work_location_id' => $branch->id]);

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside())->assertSessionHasErrors('location');
});

test('photo mode requires a photo, ignores GPS and stores it privately', function () {
    useMode(AttendanceVerificationMode::Photo);

    $this->actingAs($this->user)->post(route('attendance.check-in'), [])->assertSessionHasErrors('photo');

    $this->actingAs($this->user)->post(route('attendance.check-in'), ['photo' => photo()])->assertSessionHasNoErrors();

    $evidence = AttendanceEvidence::query()->sole();

    expect($evidence->disk)->toBe('local')
        ->and($evidence->sha256)->toHaveLength(64)
        ->and(Attendance::query()->sole()->check_in_latitude)->toBeNull();
    Storage::disk('local')->assertExists($evidence->path);
});

test('location and photo mode requires both', function () {
    useMode(AttendanceVerificationMode::LocationPhoto);

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside())->assertSessionHasErrors('photo');
    $this->actingAs($this->user)->post(route('attendance.check-in'), ['photo' => photo()])->assertSessionHasErrors('location');
    $this->actingAs($this->user)->post(route('attendance.check-in'), [...inside(), 'photo' => photo()])->assertSessionHasNoErrors();

    expect(Attendance::query()->count())->toBe(1);
});

test('the server time is used and client supplied times are ignored', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)->post(route('attendance.check-in'), [...inside(), 'check_in_at' => '2026-11-30 06:00:00']);

    expect(Attendance::query()->sole()->check_in_at->format('Y-m-d H:i'))->toBe('2026-11-30 07:55');
});

test('lateness is calculated from the shift start and tolerance', function (string $time, AttendanceStatus $status, int $minutes) {
    useMode(AttendanceVerificationMode::Location);
    Carbon::setTestNow(Carbon::parse("2026-11-30 {$time}"));

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside());

    $attendance = Attendance::query()->sole();
    expect($attendance->status)->toBe($status)->and($attendance->late_minutes)->toBe($minutes);
})->with([
    'tepat waktu' => ['07:59:00', AttendanceStatus::Present, 0],
    'dalam toleransi' => ['08:15:00', AttendanceStatus::Present, 0],
    'terlambat' => ['08:30:00', AttendanceStatus::Late, 30],
]);

test('employees cannot check in twice on the same work date', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside());
    $this->actingAs($this->user)->post(route('attendance.check-in'), inside())->assertSessionHasErrors('attendance');

    expect(Attendance::query()->count())->toBe(1);
});

test('check out closes the open attendance and requires a prior check in', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)->post(route('attendance.check-out'), inside())->assertSessionHasErrors('attendance');

    $this->actingAs($this->user)->post(route('attendance.check-in'), inside());
    Carbon::setTestNow(Carbon::parse('2026-11-30 16:05:00'));
    $this->actingAs($this->user)->post(route('attendance.check-out'), inside())->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('attendance.check-out'), inside())->assertSessionHasErrors('attendance');

    expect(Attendance::query()->sole()->check_out_at->format('H:i'))->toBe('16:05');
});

test('night shifts keep the work date of the shift start', function () {
    useMode(AttendanceVerificationMode::Location);
    $this->employee->update(['work_shift_id' => WorkShift::factory()->night()->create()->id]);

    Carbon::setTestNow(Carbon::parse('2026-11-30 22:05:00'));
    $this->actingAs($this->user)->post(route('attendance.check-in'), inside())->assertSessionHasNoErrors();

    Carbon::setTestNow(Carbon::parse('2026-12-01 07:02:00'));
    $this->actingAs($this->user)->post(route('attendance.check-out'), inside())->assertSessionHasNoErrors();

    $attendance = Attendance::query()->sole();
    expect($attendance->work_date->toDateString())->toBe('2026-11-30')
        ->and($attendance->check_out_at->toDateString())->toBe('2026-12-01');
});

test('users without a linked employee or permission cannot check in', function () {
    useMode(AttendanceVerificationMode::Photo);

    $this->actingAs(User::factory()->withPermissions('attendance-self.create')->create())
        ->post(route('attendance.check-in'), ['photo' => photo()])
        ->assertForbidden();

    $this->actingAs(Employee::factory()->withUser()->create()->user)
        ->post(route('attendance.check-in'), ['photo' => photo()])
        ->assertForbidden();
});

test('attendance photos are only visible to the owner and authorised staff', function () {
    useMode(AttendanceVerificationMode::Photo);
    $this->actingAs($this->user)->post(route('attendance.check-in'), ['photo' => photo()]);
    $evidence = AttendanceEvidence::query()->sole();

    $this->actingAs($this->user)->get(route('attendance.evidence.show', $evidence))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('attendance.evidence.show', $evidence))->assertForbidden();
    $this->actingAs(User::factory()->withPermissions('attendance.view')->create())->get(route('attendance.evidence.show', $evidence))->assertOk();
    auth()->logout();
    $this->get(route('attendance.evidence.show', $evidence))->assertRedirect(route('login'));
});

test('the attendance page shows server time and today status', function () {
    useMode(AttendanceVerificationMode::Location);

    $this->actingAs($this->user)
        ->get(route('attendance.my'))
        ->assertInertia(fn ($page) => $page
            ->component('attendance/my')
            ->where('serverTime', Carbon::now()->toIso8601String())
            ->where('canCheckIn', true)
            ->where('setting.requires_photo', false));
});
