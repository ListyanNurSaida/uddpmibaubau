<?php

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\ApplyAttendanceCorrection;
use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceCorrectionController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewAll = $user->can('attendance-corrections.view');
        abort_unless($canViewAll || $user->can('attendance-self.create'), 403);

        $scope = $canViewAll && $request->input('scope') === 'all' ? 'all' : 'mine';
        $employeeId = $user->employee?->id;

        $query = AttendanceCorrection::query()
            ->with(['employee:id,name,employee_number,user_id', 'reviewer:id,name'])
            ->when($scope === 'mine', fn ($query) => $query->where('employee_id', $employeeId ?? 0))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')));

        $records = TableQuery::fromRequest($request, sortable: ['work_date', 'created_at'], defaultSort: 'created_at')->apply($query);

        return Inertia::render('attendance/corrections', [
            'records' => $records->through(fn (AttendanceCorrection $correction) => [
                'id' => $correction->id,
                'employee' => $correction->employee?->only(['id', 'name', 'employee_number']),
                'is_mine' => $correction->employee?->user_id === $user->id,
                'can_review' => $user->isSuperAdmin() || $correction->employee?->user_id !== $user->id,
                'work_date' => $correction->work_date->toDateString(),
                'requested_check_in' => $correction->requested_check_in ? substr($correction->requested_check_in, 0, 5) : null,
                'requested_check_out' => $correction->requested_check_out ? substr($correction->requested_check_out, 0, 5) : null,
                'original_check_in_at' => $correction->original_check_in_at?->toIso8601String(),
                'original_check_out_at' => $correction->original_check_out_at?->toIso8601String(),
                'reason' => $correction->reason,
                'status' => $correction->status->value,
                'status_label' => $correction->status->label(),
                'reviewer' => $correction->reviewer?->name,
                'review_note' => $correction->review_note,
            ]),
            'scope' => $scope,
            'query' => $request->only(['scope', 'status', 'page', 'per_page', 'sort', 'direction']),
            'can' => [
                'submit' => $user->can('attendance-self.create') && $employeeId !== null,
                'viewAll' => $canViewAll,
                'approve' => $user->can('attendance-corrections.approve'),
                'reject' => $user->can('attendance-corrections.reject'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-self.create');
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, 'Akun Anda belum terhubung dengan data pegawai.');

        $validated = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subDays(31)->toDateString()],
            'requested_check_in' => ['nullable', 'date_format:H:i', 'required_without:requested_check_out'],
            'requested_check_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'work_date.after_or_equal' => 'Koreksi hanya dapat diajukan maksimal 31 hari ke belakang.',
            'requested_check_in.required_without' => 'Isi jam masuk dan/atau jam pulang yang benar.',
        ], [
            'work_date' => 'tanggal', 'requested_check_in' => 'jam masuk', 'requested_check_out' => 'jam pulang', 'reason' => 'alasan',
        ]);

        $hasPending = AttendanceCorrection::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $validated['work_date'])
            ->where('status', ApprovalStatus::Pending)
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages(['work_date' => 'Masih ada koreksi yang menunggu persetujuan untuk tanggal ini.']);
        }

        $correction = AttendanceCorrection::query()->create([
            ...$validated,
            'employee_id' => $employee->id,
            'attendance_id' => Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $validated['work_date'])->value('id'),
            'status' => ApprovalStatus::Pending,
        ]);

        $this->auditLogger->log('attendance.correction_submitted', $correction, newValues: $validated);

        return back()->with('success', 'Koreksi terkirim dan menunggu persetujuan.');
    }

    public function approve(Request $request, AttendanceCorrection $correction, ApplyAttendanceCorrection $apply): RedirectResponse
    {
        Gate::authorize('attendance-corrections.approve');
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;

        $apply->approve($request->user(), $correction, $note);

        return back()->with('success', 'Koreksi disetujui dan data absensi diperbarui.');
    }

    public function reject(Request $request, AttendanceCorrection $correction, ApplyAttendanceCorrection $apply): RedirectResponse
    {
        Gate::authorize('attendance-corrections.reject');
        $note = $request->validate(['note' => ['required', 'string', 'max:255']], attributes: ['note' => 'alasan penolakan'])['note'];

        $apply->reject($request->user(), $correction, $note);

        return back()->with('success', 'Koreksi ditolak.');
    }
}
