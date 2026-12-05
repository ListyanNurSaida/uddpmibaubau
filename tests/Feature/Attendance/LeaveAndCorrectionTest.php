<?php

use App\Enums\ApprovalStatus;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkShift;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00'));

    $this->employee = Employee::factory()->withUser()->create(['work_shift_id' => WorkShift::factory()->create()->id]);
    $this->user = grantPermissions($this->employee->user, 'attendance-self.create');
    $this->approver = User::factory()->withPermissions('leave-requests.view', 'leave-requests.approve', 'leave-requests.reject', 'attendance-corrections.view', 'attendance-corrections.approve', 'attendance-corrections.reject')->create();
});

afterEach(fn () => Carbon::setTestNow());

test('employees can submit a leave request with a private attachment', function () {
    $this->actingAs($this->user)
        ->post(route('attendance.leave-requests.store'), [
            'type' => 'sick',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'reason' => 'Demam',
            'attachment' => UploadedFile::fake()->create('surat-dokter.pdf', 200, 'application/pdf'),
        ])
        ->assertSessionHasNoErrors();

    $leave = LeaveRequest::query()->sole();

    expect($leave->status)->toBe(ApprovalStatus::Pending)->and($leave->employee_id)->toBe($this->employee->id);
    Storage::disk('local')->assertExists($leave->attachment_path);

    $this->actingAs(User::factory()->create())->get(route('attendance.leave-requests.attachment', $leave))->assertForbidden();
    $this->actingAs($this->approver)->get(route('attendance.leave-requests.attachment', $leave))->assertOk();
});

test('overlapping leave requests are rejected', function () {
    LeaveRequest::factory()->create(['employee_id' => $this->employee->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-03']);

    $this->actingAs($this->user)
        ->post(route('attendance.leave-requests.store'), ['type' => 'permission', 'start_date' => '2026-12-03', 'end_date' => '2026-12-04', 'reason' => 'Urusan keluarga'])
        ->assertSessionHasErrors('start_date');
});

test('leave requests are approved by authorised staff and audited', function () {
    $leave = LeaveRequest::factory()->create(['employee_id' => $this->employee->id]);

    $this->actingAs($this->approver)->post(route('attendance.leave-requests.approve', $leave))->assertSessionHasNoErrors();

    expect($leave->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($leave->fresh()->reviewed_by)->toBe($this->approver->id)
        ->and(AuditLog::query()->where('event', 'leave_requests.approved')->exists())->toBeTrue();
});

test('rejecting a request requires a reason', function () {
    $leave = LeaveRequest::factory()->create(['employee_id' => $this->employee->id]);

    $this->actingAs($this->approver)->post(route('attendance.leave-requests.reject', $leave))->assertSessionHasErrors('note');
    $this->actingAs($this->approver)->post(route('attendance.leave-requests.reject', $leave), ['note' => 'Kuota habis'])->assertSessionHasNoErrors();

    expect($leave->fresh()->status)->toBe(ApprovalStatus::Rejected);
});

test('approvers cannot process their own requests', function () {
    $selfApprover = grantPermissions($this->user, 'leave-requests.approve');
    $leave = LeaveRequest::factory()->create(['employee_id' => $this->employee->id]);

    $this->actingAs($selfApprover)->post(route('attendance.leave-requests.approve', $leave))->assertSessionHasErrors('status');

    expect($leave->fresh()->status)->toBe(ApprovalStatus::Pending);
});

test('employees without approve permission cannot approve', function () {
    $leave = LeaveRequest::factory()->create();

    $this->actingAs($this->user)->post(route('attendance.leave-requests.approve', $leave))->assertForbidden();
});

test('an approved correction creates the missing attendance and keeps an audit trail', function () {
    $this->actingAs($this->user)
        ->post(route('attendance.corrections.store'), ['work_date' => '2026-11-28', 'requested_check_in' => '08:40', 'requested_check_out' => '16:00', 'reason' => 'GPS bermasalah'])
        ->assertSessionHasNoErrors();

    $correction = AttendanceCorrection::query()->sole();
    $this->actingAs($this->approver)->post(route('attendance.corrections.approve', $correction))->assertSessionHasNoErrors();

    $attendance = Attendance::query()->sole();

    expect($attendance->source)->toBe('correction')
        ->and($attendance->check_in_at->format('Y-m-d H:i'))->toBe('2026-11-28 08:40')
        ->and($attendance->status)->toBe(AttendanceStatus::Late)
        ->and($attendance->late_minutes)->toBe(40)
        ->and($correction->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(AuditLog::query()->where('event', 'attendance.corrected')->value('reason'))->toBe('GPS bermasalah');
});

test('an approved correction updates existing attendance and stores the original values', function () {
    $attendance = Attendance::factory()->create([
        'employee_id' => $this->employee->id,
        'work_date' => '2026-11-28',
        'check_in_at' => '2026-11-28 07:55:00',
        'check_out_at' => null,
    ]);
    $correction = AttendanceCorrection::factory()->create(['employee_id' => $this->employee->id, 'work_date' => '2026-11-28', 'requested_check_in' => null, 'requested_check_out' => '16:10:00']);

    $this->actingAs($this->approver)->post(route('attendance.corrections.approve', $correction))->assertSessionHasNoErrors();

    expect($attendance->fresh()->check_in_at->format('H:i'))->toBe('07:55')
        ->and($attendance->fresh()->check_out_at->format('H:i'))->toBe('16:10')
        ->and($correction->fresh()->original_check_in_at->format('H:i'))->toBe('07:55')
        ->and($correction->fresh()->original_check_out_at)->toBeNull();
});

test('corrections cannot be requested for future dates or more than 31 days back', function (string $date) {
    $this->actingAs($this->user)
        ->post(route('attendance.corrections.store'), ['work_date' => $date, 'requested_check_in' => '08:00', 'reason' => 'Lupa'])
        ->assertSessionHasErrors('work_date');
})->with(['besok' => ['2026-12-01'], 'terlalu lama' => ['2026-10-01']]);

test('rejected corrections leave attendance unchanged', function () {
    $correction = AttendanceCorrection::factory()->create(['employee_id' => $this->employee->id]);

    $this->actingAs($this->approver)->post(route('attendance.corrections.reject', $correction), ['note' => 'Tidak ada bukti'])->assertSessionHasNoErrors();

    expect($correction->fresh()->status)->toBe(ApprovalStatus::Rejected)->and(Attendance::query()->count())->toBe(0);
});
