<?php

namespace App\Actions\IdentityAccess;

use App\Models\User;
use App\Services\Access\AccessGrantGuard;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menonaktifkan / mengaktifkan kembali akun pengguna.
 * Penonaktifan wajib beralasan dan langsung mengakhiri seluruh sesi.
 */
class SetUserActiveStatus
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected AccessGrantGuard $grantGuard,
        protected ForceLogoutUser $forceLogoutUser,
    ) {}

    public function deactivate(User $actor, User $user, string $reason): void
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages(['reason' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $this->grantGuard->ensureSuperAdminRemains($user, willBeSuperAdmin: true, willBeActive: false, field: 'reason');

        DB::transaction(function () use ($user, $reason): void {
            $user->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => $reason,
            ])->save();

            $this->forceLogoutUser->handle($user, audit: false);

            $this->auditLogger->log('users.deactivated', $user, ['is_active' => true], ['is_active' => false], reason: $reason);
        });
    }

    public function activate(User $user): void
    {
        $user->forceFill([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivation_reason' => null,
        ])->save();

        $this->auditLogger->log('users.activated', $user, ['is_active' => false], ['is_active' => true]);
    }
}
