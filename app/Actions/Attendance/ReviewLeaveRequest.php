<?php

namespace App\Actions\Attendance;

use App\Enums\ApprovalStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;

class ReviewLeaveRequest
{
    use ReviewRequest;

    public function __construct(protected AuditLogger $auditLogger) {}

    public function approve(User $reviewer, LeaveRequest $leaveRequest, ?string $note = null): void
    {
        $this->review($reviewer, $leaveRequest, ApprovalStatus::Approved, $note);
    }

    public function reject(User $reviewer, LeaveRequest $leaveRequest, string $note): void
    {
        $this->review($reviewer, $leaveRequest, ApprovalStatus::Rejected, $note);
    }

    protected function review(User $reviewer, LeaveRequest $leaveRequest, ApprovalStatus $status, ?string $note): void
    {
        $leaveRequest->loadMissing('employee');
        $this->ensureReviewable($reviewer, $leaveRequest);

        $leaveRequest->update([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        $this->auditLogger->log(
            $status === ApprovalStatus::Approved ? 'leave_requests.approved' : 'leave_requests.rejected',
            $leaveRequest,
            ['status' => ApprovalStatus::Pending->value],
            ['status' => $status->value],
            reason: $note,
        );
    }
}
