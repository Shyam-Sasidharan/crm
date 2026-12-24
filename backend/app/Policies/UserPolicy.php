<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $target): bool
    {
        if (! $user->can('users.view')) {
            return false;
        }

        return $user->isSuperAdmin() || ($user->organization_id !== null && $user->organization_id === $target->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    public function update(User $user, User $target): bool
    {
        if (! $user->can('users.update')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        return $user->organization_id !== null && $user->organization_id === $target->organization_id;
    }

    public function updateStatus(User $user, User $target): bool
    {
        if (! $user->can('users.deactivate')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        return $user->organization_id !== null && $user->organization_id === $target->organization_id;
    }

    public function assignRoles(User $user, User $target): bool
    {
        if (! $user->can('users.assign_roles')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        return $user->organization_id !== null && $user->organization_id === $target->organization_id;
    }

    public function resendInvitation(User $user, User $target): bool
    {
        return $this->update($user, $target);
    }
}
