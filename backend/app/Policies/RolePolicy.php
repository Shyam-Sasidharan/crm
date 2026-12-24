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

    public function view(User $user, Role $role): bool
    {
        if (! $user->can('roles.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($role->isPlatformScope()) {
            return false;
        }

        return $role->organization_id === null || $role->organization_id === $user->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can('roles.create');
    }

    public function update(User $user, Role $role): bool
    {
        if (! $user->can('roles.update') && ! $user->can('permissions.assign')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($role->is_system || $role->isPlatformScope()) {
            return false;
        }

        return $role->organization_id !== null && $role->organization_id === $user->organization_id;
    }

    public function delete(User $user, Role $role): bool
    {
        if (! $user->can('roles.delete') || $role->is_system || $role->isPlatformScope()) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $role->organization_id !== null && $role->organization_id === $user->organization_id;
    }
}
