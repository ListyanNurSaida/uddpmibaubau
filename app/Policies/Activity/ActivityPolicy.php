<?php

namespace App\Policies\Activity;

use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('activities.view');
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->can('activities.view');
    }

    public function create(User $user): bool
    {
        return $user->can('activities.create');
    }

    public function update(User $user, Activity $activity): bool
    {
        return $user->can('activities.update') && $activity->status !== 'archived';
    }

    public function approve(User $user, Activity $activity): bool
    {
        return $user->can('activities.approve');
    }

    public function reject(User $user, Activity $activity): bool
    {
        return $user->can('activities.reject');
    }

    public function export(User $user): bool
    {
        return $user->can('activities.export');
    }
}
