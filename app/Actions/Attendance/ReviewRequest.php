<?php

namespace App\Actions\Attendance;

use App\Enums\ApprovalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bersama persetujuan pengajuan (izin & koreksi).
 */
trait ReviewRequest
{
    /**
     * @throws ValidationException
     */
    protected function ensureReviewable(User $reviewer, Model $request): void
    {
        if ($request->getAttribute('status') !== ApprovalStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diproses.']);
        }

        if (! $reviewer->isSuperAdmin() && $request->getAttribute('employee')?->user_id === $reviewer->id) {
            throw ValidationException::withMessages(['status' => 'Anda tidak dapat memproses pengajuan Anda sendiri.']);
        }
    }
}
