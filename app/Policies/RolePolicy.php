<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->can('roles.create');
    }

    /**
     * Role Super Administrator hanya dapat diubah oleh Super Administrator
     * (Gate::before) dan tidak memiliki daftar permission yang perlu diedit.
     */
    public function update(User $user, Role $role): bool
    {
        return ! $role->is_super_admin && $user->can('roles.update');
    }

    /**
     * Role bawaan sistem dan role yang masih dipakai tidak dapat dihapus.
     */
    public function delete(User $user, Role $role): bool
    {
        return ! $role->is_system && ! $role->is_super_admin && $user->can('roles.delete');
    }
}
