<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\ConflictException;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;

class AdminSafetyGuard
{
    public function ensureCanDeactivate(User $target, User $actor): void
    {
        if ($target->id === $actor->id) {
            throw new ConflictException('You cannot deactivate your own account.');
        }

        if ($target->isSuperAdmin() && $target->isActive()) {
            $remaining = User::query()
                ->role(PermissionRegistry::SUPER_ADMIN_ROLE)
                ->where('status', UserStatus::Active->value)
                ->where('id', '!=', $target->id)
                ->count();

            if ($remaining === 0) {
                throw new ConflictException('Cannot deactivate the final active Super Admin account.');
            }
        }

        if ($target->isOrgAdmin() && $target->organization_id !== null && $target->isActive()) {
            $remaining = User::query()
                ->role(PermissionRegistry::ORG_ADMIN_ROLE)
                ->where('organization_id', $target->organization_id)
                ->where('status', UserStatus::Active->value)
                ->where('id', '!=', $target->id)
                ->count();

            if ($remaining === 0) {
                throw new ConflictException('Cannot deactivate the final active Organization Admin for this organization.');
            }
        }
    }

    /**
     * @param  list<string>  $newRoleNames
     */
    public function ensureCanChangeRoles(User $target, array $newRoleNames): void
    {
        if ($target->isSuperAdmin() && ! in_array(PermissionRegistry::SUPER_ADMIN_ROLE, $newRoleNames, true)) {
            $remaining = User::query()
                ->role(PermissionRegistry::SUPER_ADMIN_ROLE)
                ->where('status', UserStatus::Active->value)
                ->where('id', '!=', $target->id)
                ->count();

            if ($remaining === 0) {
                throw new ConflictException('Cannot remove the Super Admin role from the final active Super Admin.');
            }
        }

        if (
            $target->isOrgAdmin()
            && $target->organization_id !== null
            && ! in_array(PermissionRegistry::ORG_ADMIN_ROLE, $newRoleNames, true)
        ) {
            $remaining = User::query()
                ->role(PermissionRegistry::ORG_ADMIN_ROLE)
                ->where('organization_id', $target->organization_id)
                ->where('status', UserStatus::Active->value)
                ->where('id', '!=', $target->id)
                ->count();

            if ($remaining === 0) {
                throw new ConflictException('Cannot remove the Organization Admin role from the final active administrator of this organization.');
            }
        }
    }

    /**
     * @param  list<string>  $permissionNames
     */
    public function ensureKeepsLockedPermissions(Role $role, array $permissionNames): void
    {
        $removed = array_diff($role->lockedPermissions(), $permissionNames);
        if ($removed === []) {
            return;
        }

        throw new ConflictException($role->isSuperAdminRole()
            ? 'The Super Admin role always has every permission. Its permissions cannot be removed.'
            : "The {$role->name} role must keep these essential permissions: ".implode(', ', $removed).'.');
    }

    public function ensureCanDeleteRole(Role $role): void
    {
        if ($role->is_system) {
            throw new ConflictException('System-protected roles cannot be deleted.');
        }

        if ($role->users()->exists()) {
            throw new ConflictException('Cannot delete a role that is currently assigned to one or more users.');
        }
    }
}
