<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionRegistry::groups() as $module => $meta) {
            foreach ($meta['permissions'] as $name => $description) {
                Permission::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    [
                        'module' => $module,
                        'description' => $description,
                    ]
                );
            }
        }

        foreach (PermissionRegistry::defaultRoles() as $roleDef) {
            $role = Role::query()->whereNull('organization_id')
                ->where('name', $roleDef['name'])
                ->where('guard_name', 'web')
                ->first();

            if (! $role) {
                $role = Role::query()->create([
                    'organization_id' => null,
                    'name' => $roleDef['name'],
                    'guard_name' => 'web',
                    'scope' => $roleDef['scope']->value,
                    'is_system' => true,
                    'description' => $roleDef['description'],
                ]);
            } else {
                $role->forceFill([
                    'scope' => $roleDef['scope']->value,
                    'is_system' => true,
                    'description' => $roleDef['description'],
                ])->save();
            }

            $role->syncPermissions($roleDef['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
