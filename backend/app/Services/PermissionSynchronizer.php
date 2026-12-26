<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Brings the permission tables in line with PermissionRegistry without undoing
 * changes an administrator has made to the system roles.
 */
class PermissionSynchronizer
{
    public function __construct(private readonly PermissionRegistrar $registrar)
    {
    }

    public function sync(): void
    {
        $this->registrar->forgetCachedPermissions();

        DB::transaction(function () {
            $added = $this->syncPermissions();

            foreach (PermissionRegistry::defaultRoles() as $definition) {
                $this->syncRole($definition, $added);
            }
        });

        $this->registrar->forgetCachedPermissions();
    }

    /** Creates missing permissions only when a registered one has no database row yet. */
    public function ensureRegistered(): void
    {
        $names = PermissionRegistry::allPermissions();
        $known = Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->count();

        if ($known < count($names)) {
            $this->sync();
        }
    }

    /**
     * @return list<string> names of the permissions that did not exist before
     */
    private function syncPermissions(): array
    {
        $added = [];
        foreach (PermissionRegistry::groups() as $module => $meta) {
            foreach ($meta['permissions'] as $name => $description) {
                $permission = Permission::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['module' => $module, 'description' => $description],
                );
                if ($permission->wasRecentlyCreated) {
                    $added[] = $name;
                }
            }
        }

        return $added;
    }

    /**
     * @param  array{name: string, scope: \App\Enums\RoleScope, description: string, permissions: list<string>}  $definition
     * @param  list<string>  $added
     */
    private function syncRole(array $definition, array $added): void
    {
        $role = Role::query()->whereNull('organization_id')
            ->where('name', $definition['name'])
            ->where('guard_name', 'web')
            ->first();

        if (! $role) {
            Role::query()->create([
                'organization_id' => null,
                'name' => $definition['name'],
                'guard_name' => 'web',
                'scope' => $definition['scope']->value,
                'is_system' => true,
                'description' => $definition['description'],
            ])->syncPermissions($definition['permissions']);

            return;
        }

        $role->forceFill(['scope' => $definition['scope']->value, 'is_system' => true])->save();

        // Super Admin always holds everything. Other existing roles only receive the defaults for
        // permissions that are new, so a permission revoked by an administrator stays revoked.
        $expected = $role->isSuperAdminRole()
            ? $definition['permissions']
            : array_intersect($definition['permissions'], $added);
        $missing = array_diff($expected, $role->permissions()->pluck('name')->all());

        if ($missing !== []) {
            $role->givePermissionTo(array_values($missing));
        }
    }
}
