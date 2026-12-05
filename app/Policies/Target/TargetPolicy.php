<?php

namespace App\Policies\Target;

use App\Models\Target;
use App\Models\User;

class TargetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('targets.view');
    }

    public function view(User $user, Target $target): bool
    {
        return $user->can('targets.view');
    }

    public function create(User $user): bool
    {
        return $user->can('targets.create');
    }

    public function update(User $user, Target $target): bool
    {
        return $user->can('targets.update');
    }

    public function approve(User $user, Target $target): bool
    {
        return $user->can('targets.approve');
    }

    public function reject(User $user, Target $target): bool
    {
        return $user->can('targets.reject');
    }

    public function export(User $user): bool
    {
        return $user->can('targets.export');
    }
}
