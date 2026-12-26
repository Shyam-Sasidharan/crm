<?php

namespace App\Services;

use App\Enums\RoleScope;
use App\Exceptions\ConflictException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

class RoleAuthorizationService
{
    public function __construct(private readonly PermissionSynchronizer $synchronizer)
    {
    }

    /**
     * Validate that the actor is authorized to assign every requested role name
     * to a user belonging to $targetOrganizationId.
     *
     * @param  list<string>  $roleNames
     * @return Collection<int, Role>
     *
     * @throws AuthorizationException
     */
    public function resolveAssignableRoles(User $actor, array $roleNames, ?int $targetOrganizationId): Collection
    {
        if (empty($roleNames)) {
            return collect();
        }

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->where(function ($q) use ($targetOrganizationId) {
                $q->whereNull('organization_id');
                if ($targetOrganizationId !== null) {
                    $q->orWhere('organization_id', $targetOrganizationId);
                }
            })
            ->with('permissions')
            ->get();

        // Ensure every requested name matched a valid role in scope.
        $foundNames = $roles->pluck('name')->unique()->all();
        $missing = array_diff(array_unique($roleNames), $foundNames);
        if (! empty($missing)) {
            throw new AuthorizationException('One or more selected roles are not available for this organization.');
        }

        if ($actor->isSuperAdmin()) {
            return $roles;
        }

        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();

        foreach ($roles as $role) {
            if ($role->isPlatformScope() || $role->name === PermissionRegistry::SUPER_ADMIN_ROLE) {
                throw new AuthorizationException('You are not authorized to assign platform-level roles.');
            }

            if ($role->organization_id !== null && $role->organization_id !== $actor->organization_id) {
                throw new AuthorizationException('You cannot assign roles belonging to another organization.');
            }

            $rolePermissions = $role->permissions->pluck('name')->all();
            $excess = array_diff($rolePermissions, $actorPermissions);
            if (! empty($excess)) {
                throw new AuthorizationException('You cannot assign a role containing permissions beyond your own access.');
            }
        }

        return $roles;
    }

    /**
     * Validate that the actor is authorized to grant every requested permission to a role.
     *
     * @param  list<string>  $permissionNames
     * @return Collection<int, Permission>
     *
     * @throws AuthorizationException
     */
    public function resolveAssignablePermissions(User $actor, array $permissionNames, RoleScope $roleScope): Collection
    {
        if (empty($permissionNames)) {
            return collect();
        }

        // A permission added by a new module may not have its database row yet.
        $this->synchronizer->ensureRegistered();

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionNames)
            ->get();

        $platformOnly = PermissionRegistry::platformOnlyPermissions();

        if ($roleScope === RoleScope::Organization) {
            $forbidden = $permissions->pluck('name')->intersect($platformOnly);
            if ($forbidden->isNotEmpty()) {
                throw new ConflictException('Organization-scoped roles cannot include platform-only permissions.');
            }
        }

        if ($actor->isSuperAdmin()) {
            return $permissions;
        }

        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();
        $excess = array_diff($permissions->pluck('name')->all(), $actorPermissions);
        if (! empty($excess)) {
            throw new AuthorizationException('You cannot assign permissions beyond your own granted privileges.');
        }

        return $permissions;
    }
}
