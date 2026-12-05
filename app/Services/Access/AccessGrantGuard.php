<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Mencegah eskalasi hak akses: pengguna hanya dapat memberikan role/permission
 * yang seluruhnya juga ia miliki, dan hanya Super Administrator yang dapat
 * memberikan role Super Administrator.
 */
class AccessGrantGuard
{
    /**
     * @param  iterable<int>  $roleIds
     * @param  iterable<int>  $permissionIds
     *
     * @throws ValidationException
     */
    public function ensureCanGrant(User $actor, iterable $roleIds = [], iterable $permissionIds = [], string $field = 'roles'): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $roles = Role::query()->with('permissions:id,name')->whereKey(collect($roleIds)->all())->get();

        if ($roles->contains('is_super_admin', true)) {
            throw ValidationException::withMessages([$field => 'Hanya Super Administrator yang dapat memberikan role Super Administrator.']);
        }

        $requested = $roles->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->merge(Permission::query()->whereKey(collect($permissionIds)->all())->pluck('name'))
            ->unique();

        $missing = $requested->diff($actor->permissionNames());

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => 'Anda tidak dapat memberikan hak akses yang tidak Anda miliki: '.$missing->implode(', ').'.',
            ]);
        }
    }

    /**
     * Pastikan sistem tidak kehilangan Super Administrator aktif terakhir.
     *
     * @throws ValidationException
     */
    public function ensureSuperAdminRemains(User $target, bool $willBeSuperAdmin, bool $willBeActive = true, string $field = 'roles'): void
    {
        if (! $target->isSuperAdmin() || ($willBeSuperAdmin && $willBeActive)) {
            return;
        }

        $otherActiveSuperAdmins = User::query()
            ->active()
            ->whereKeyNot($target->getKey())
            ->whereHas('roles', fn ($query) => $query->where('is_super_admin', true))
            ->exists();

        if (! $otherActiveSuperAdmins) {
            throw ValidationException::withMessages([$field => 'Harus ada minimal satu Super Administrator aktif.']);
        }
    }
}
