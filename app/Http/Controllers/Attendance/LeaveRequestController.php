<?php

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\ReviewLeaveRequest;
use App\Enums\ApprovalStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRequestController extends Controller
{
    public const ATTACHMENT_DISK = 'local';

    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewAll = $user->can('leave-requests.view');
        abort_unless($canViewAll || $user->can('attendance-self.create'), 403);

        $scope = $canViewAll && $request->input('scope') === 'all' ? 'all' : 'mine';
        $employeeId = $user->employee?->id;

        $query = LeaveRequest::query()
            ->with(['employee:id,name,employee_number,user_id', 'reviewer:id,name'])
            ->when($scope === 'mine', fn ($query) => $query->where('employee_id', $employeeId ?? 0))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')));

        $records = TableQuery::fromRequest($request, sortable: ['start_date', 'created_at'], defaultSort: 'created_at')->apply($query);

        return Inertia::render('attendance/leave-requests', [
            'records' => $records->through(fn (LeaveRequest $leave) => [
                'id' => $leave->id,
                'employee' => $leave->employee?->only(['id', 'name', 'employee_number']),
                'is_mine' => $leave->employee?->user_id === $user->id,
                'can_review' => $user->isSuperAdmin() || $leave->employee?->user_id !== $user->id,
                'type' => $leave->type->value,
                'type_label' => $leave->type->label(),
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'days' => $leave->start_date->diffInDays($leave->end_date) + 1,
                'reason' => $leave->reason,
                'has_attachment' => $leave->attachment_path !== null,
                'status' => $leave->status->value,
                'status_label' => $leave->status->label(),
                'reviewer' => $leave->reviewer?->name,
                'reviewed_at' => $leave->reviewed_at?->toIso8601String(),
                'review_note' => $leave->review_note,
            ]),
            'scope' => $scope,
            'query' => $request->only(['scope', 'status', 'type', 'page', 'per_page', 'sort', 'direction']),
            'types' => LeaveType::options(),
            'can' => [
                'submit' => $user->can('attendance-self.create') && $employeeId !== null,
                'viewAll' => $canViewAll,
                'approve' => $user->can('leave-requests.approve'),
                'reject' => $user->can('leave-requests.reject'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attendance-self.create');
        $employee = $request->user()->employee;
        abort_if($employee === null, 403, 'Akun Anda belum terhubung dengan data pegawai.');

        $validated = $request->validate([
            'type' => ['required', Rule::enum(LeaveType::class)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:4096'],
        ], attributes: [
            'type' => 'jenis', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai', 'reason' => 'alasan', 'attachment' => 'lampiran',
        ]);

        $overlaps = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [ApprovalStatus::Pending, ApprovalStatus::Approved])
            ->whereDate('start_date', '<=', $validated['end_date'])
            ->whereDate('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['start_date' => 'Sudah ada pengajuan lain pada rentang tanggal tersebut.']);
        }

        DB::transaction(function () use ($request, $employee, $validated): void {
            $path = $request->file('attachment')?->store('leave-requests/'.now()->format('Y/m'), self::ATTACHMENT_DISK);

            if ($path !== null) {
                DB::afterRollBack(fn () => Storage::disk(self::ATTACHMENT_DISK)->delete($path));
            }

            $leave = LeaveRequest::query()->create([
                ...collect($validated)->except('attachment')->all(),
                'employee_id' => $employee->id,
                'attachment_path' => $path,
                'status' => ApprovalStatus::Pending,
            ]);

            $this->auditLogger->log('leave_requests.submitted', $leave, newValues: collect($validated)->except('attachment')->all());
        });

        return back()->with('success', 'Pengajuan terkirim dan menunggu persetujuan.');
    }

    public function destroy(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin() || $leaveRequest->employee?->user_id === $request->user()->id, 403);

        if ($leaveRequest->status !== ApprovalStatus::Pending) {
            return back()->with('error', 'Hanya pengajuan yang masih menunggu yang dapat dibatalkan.');
        }

        DB::transaction(function () use ($leaveRequest): void {
            $this->auditLogger->log('leave_requests.cancelled', $leaveRequest, oldValues: $leaveRequest->only(['type', 'start_date', 'end_date']));

            if ($leaveRequest->attachment_path) {
                Storage::disk(self::ATTACHMENT_DISK)->delete($leaveRequest->attachment_path);
            }

            $leaveRequest->delete();
        });

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function approve(Request $request, LeaveRequest $leaveRequest, ReviewLeaveRequest $review): RedirectResponse
    {
        Gate::authorize('leave-requests.approve');
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;

        $review->approve($request->user(), $leaveRequest, $note);

        return back()->with('success', 'Pengajuan disetujui.');
    }

    public function reject(Request $request, LeaveRequest $leaveRequest, ReviewLeaveRequest $review): RedirectResponse
    {
        Gate::authorize('leave-requests.reject');
        $note = $request->validate(['note' => ['required', 'string', 'max:255']], attributes: ['note' => 'alasan penolakan'])['note'];

        $review->reject($request->user(), $leaveRequest, $note);

        return back()->with('success', 'Pengajuan ditolak.');
    }

    public function attachment(Request $request, LeaveRequest $leaveRequest): StreamedResponse
    {
        $isOwner = $leaveRequest->employee?->user_id === $request->user()->id;
        abort_unless($isOwner || $request->user()->can('leave-requests.view'), 403);
        abort_if($leaveRequest->attachment_path === null || ! Storage::disk(self::ATTACHMENT_DISK)->exists($leaveRequest->attachment_path), 404);

        return Storage::disk(self::ATTACHMENT_DISK)->response($leaveRequest->attachment_path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }
}
