<?php

namespace App\Actions\IdentityAccess;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mengakhiri seluruh sesi aktif pengguna (memerlukan SESSION_DRIVER=database)
 * dan membatalkan token "ingat saya".
 */
class ForceLogoutUser
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(User $user, ?string $reason = null, bool $audit = true): int
    {
        $deletedSessions = config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete()
            : 0;

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if ($audit) {
            $this->auditLogger->log('users.force_logout', $user, metadata: ['sessions_ended' => $deletedSessions], reason: $reason);
        }

        return $deletedSessions;
    }
}
