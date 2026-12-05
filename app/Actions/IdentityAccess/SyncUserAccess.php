<?php

namespace App\Actions\IdentityAccess;

use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessGrantGuard;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Menetapkan role dan permission langsung milik seorang pengguna.
 */
class SyncUserAccess
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected AccessGrantGuard $grantGuard,
    ) {}

    /**
     * @param  list<int>  $roleIds
     * @param  list<int>  $permissionIds
     */
    public function handle(User $actor, User $user, array $roleIds, array $permissionIds): void
    {
        $user->loadMissing(['roles', 'permissions']);

        $newRoles = array_values(array_diff($roleIds, $user->roles->modelKeys()));
        $newPermissions = array_values(array_diff($permissionIds, $user->permissions->modelKeys()));
        $this->grantGuard->ensureCanGrant($actor, $newRoles, $newPermissions);

        $willBeSuperAdmin = Role::query()->whereKey($roleIds)->where('is_super_admin', true)->exists();
        $this->grantGuard->ensureSuperAdminRemains($user, $willBeSuperAdmin);

        DB::transaction(function () use ($user, $roleIds, $permissionIds): void {
            $before = [
                'roles' => $user->roles->pluck('name')->sort()->values()->all(),
                'permissions' => $user->permissions->pluck('name')->sort()->values()->all(),
            ];

            $user->roles()->sync($roleIds);
            $user->permissions()->sync($permissionIds);
            $user->flushPermissionCache();
            $user->load(['roles', 'permissions']);

            $this->auditLogger->log('users.access_updated', $user, $before, [
                'roles' => $user->roles->pluck('name')->sort()->values()->all(),
                'permissions' => $user->permissions->pluck('name')->sort()->values()->all(),
            ]);
        });
    }
}
