<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('employees.view');
    }

    /**
     * Pegawai selalu boleh melihat profilnya sendiri.
     */
    public function view(User $user, Employee $employee): bool
    {
        return $user->can('employees.view') || $employee->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->can('employees.create');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can('employees.update');
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->can('employees.delete') && $employee->user_id !== $user->id;
    }
}
