<?php

namespace App\Policies\Publication;

use App\Models\Publication;
use App\Models\User;

class PublicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('publications.view');
    }

    public function view(User $user, Publication $publication): bool
    {
        return $user->can('publications.view');
    }

    public function create(User $user): bool
    {
        return $user->can('publications.create');
    }

    public function update(User $user, Publication $publication): bool
    {
        return $user->can('publications.update') && $publication->canEditDirectly();
    }

    public function approve(User $user, Publication $publication): bool
    {
        return $user->can('publications.approve');
    }

    public function reject(User $user, Publication $publication): bool
    {
        return $user->can('publications.reject');
    }

    public function export(User $user, Publication $publication): bool
    {
        return $user->can('publications.export') && $publication->canExportOfficial();
    }
}
