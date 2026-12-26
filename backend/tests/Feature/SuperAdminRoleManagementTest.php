<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionSynchronizer;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SuperAdminRoleManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $orgA;
    private Organization $orgB;
    private User $super;
    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->orgA = Organization::factory()->create();
        $this->orgB = Organization::factory()->create();
        $this->super = $this->member($this->orgA, PermissionRegistry::SUPER_ADMIN_ROLE);
        $this->adminA = $this->member($this->orgA, PermissionRegistry::ORG_ADMIN_ROLE);
    }

    private function member(?Organization $org, ?string $role = null): User
    {
        $user = User::factory()->create(['organization_id' => $org?->id]);

        return $role ? $user->assignRole($role) : $user;
    }

    private function systemRole(string $name): Role
    {
        return Role::query()->whereNull('organization_id')->where('name', $name)->firstOrFail();
    }

    private function customRole(?Organization $org, string $name, array $permissions = ['dashboard.view']): Role
    {
        $role = Role::query()->create(['organization_id' => $org?->id, 'name' => $name, 'guard_name' => 'web', 'scope' => 'organization', 'is_system' => false]);

        return $role->syncPermissions($permissions);
    }

    /** The reported defect: the editor sent the untouched permission list and every save was refused. */
    public function test_saving_an_administrator_role_with_its_current_permissions_succeeds(): void
    {
        foreach ([PermissionRegistry::SUPER_ADMIN_ROLE, PermissionRegistry::ORG_ADMIN_ROLE] as $name) {
            $role = $this->systemRole($name);
            $before = $role->permissions->pluck('name')->sort()->values()->all();

            $this->actingAs($this->super, 'sanctum')
                ->patchJson("/api/v1/roles/{$role->id}", ['description' => 'Edited', 'permissions' => $before])
                ->assertOk()->assertJsonPath('data.description', 'Edited');

            $this->assertSame($before, $role->fresh()->permissions->pluck('name')->sort()->values()->all());
        }
    }

    public function test_super_admin_changes_organization_admin_but_essentials_stay(): void
    {
        $role = $this->systemRole(PermissionRegistry::ORG_ADMIN_ROLE);
        $current = $role->permissions->pluck('name')->all();

        $this->actingAs($this->super, 'sanctum')
            ->patchJson("/api/v1/roles/{$role->id}", ['permissions' => array_values(array_diff($current, ['leads.export']))])
            ->assertOk();
        $this->assertFalse($this->adminA->fresh()->can('leads.export'));

        $response = $this->actingAs($this->super, 'sanctum')
            ->patchJson("/api/v1/roles/{$role->id}", ['permissions' => array_values(array_diff($current, ['users.assign_roles']))])
            ->assertStatus(409);
        $this->assertStringContainsString('users.assign_roles', $response->json('message'));

        $this->actingAs($this->super, 'sanctum')
            ->patchJson("/api/v1/roles/{$role->id}", ['permissions' => $current])
            ->assertOk();
        $this->assertTrue($this->adminA->fresh()->can('leads.export'));
    }

    public function test_super_admin_role_cannot_lose_permissions_or_be_renamed_or_deleted(): void
    {
        $role = $this->systemRole(PermissionRegistry::SUPER_ADMIN_ROLE);
        $this->actingAs($this->super, 'sanctum');

        $this->patchJson("/api/v1/roles/{$role->id}", ['permissions' => ['dashboard.view']])->assertStatus(409);
        $this->patchJson("/api/v1/roles/{$role->id}", ['name' => 'Root'])->assertStatus(409);
        $this->deleteJson("/api/v1/roles/{$role->id}")->assertStatus(409);
        $this->assertCount(count(PermissionRegistry::allPermissions()), $role->fresh()->permissions);
    }

    public function test_super_admin_manages_roles_and_assignments_in_another_organization(): void
    {
        $this->actingAs($this->super, 'sanctum');
        $id = $this->postJson('/api/v1/roles', ['name' => 'Field Agent', 'organization_id' => $this->orgB->id, 'permissions' => ['dashboard.view']])
            ->assertCreated()->assertJsonPath('data.organization.id', $this->orgB->id)->json('data.id');

        $this->getJson("/api/v1/roles/{$id}")->assertOk();
        $this->patchJson("/api/v1/roles/{$id}", ['name' => 'Field Lead', 'permissions' => ['dashboard.view', 'leads.view']])->assertOk();

        $member = $this->member($this->orgB, 'Viewer');
        $this->patchJson("/api/v1/users/{$member->id}", ['roles' => ['Field Lead']])->assertOk()->assertJsonPath('data.roles.0.id', $id);
        $this->deleteJson("/api/v1/roles/{$id}")->assertStatus(409);
        $this->patchJson("/api/v1/users/{$member->id}", ['roles' => ['Viewer']])->assertOk();
        $this->deleteJson("/api/v1/roles/{$id}")->assertOk();
        $this->assertNull(Role::query()->find($id));

        // A role of organization B is never assignable to someone in organization A.
        $this->customRole($this->orgB, 'Only B');
        $this->patchJson("/api/v1/users/{$this->adminA->id}", ['roles' => ['Only B']])->assertForbidden();
    }

    public function test_shared_role_is_created_on_request_and_needs_a_name_free_everywhere(): void
    {
        $this->customRole($this->orgB, 'Taken In B');
        $this->actingAs($this->super, 'sanctum');

        $this->postJson('/api/v1/roles', ['name' => 'Taken In B', 'organization_id' => null])->assertStatus(422);
        $this->postJson('/api/v1/roles', ['name' => 'Shared Role', 'organization_id' => null])
            ->assertCreated()->assertJsonPath('data.organization_id', null);
        // Without the field the role still belongs to the Super Admin's own organization.
        $this->postJson('/api/v1/roles', ['name' => 'Own Role'])->assertCreated()->assertJsonPath('data.organization_id', $this->orgA->id);
    }

    public function test_restricted_users_stay_restricted(): void
    {
        $roleB = $this->customRole($this->orgB, 'B Role');
        $shared = $this->customRole(null, 'Shared By Platform');
        $ownRole = $this->customRole($this->orgA, 'A Role');

        $this->actingAs($this->adminA, 'sanctum');
        foreach ([$roleB, $shared, $this->systemRole('Viewer'), $this->systemRole(PermissionRegistry::ORG_ADMIN_ROLE), $this->systemRole(PermissionRegistry::SUPER_ADMIN_ROLE)] as $role) {
            $this->patchJson("/api/v1/roles/{$role->id}", ['description' => 'x'])->assertForbidden();
            $this->patchJson("/api/v1/roles/{$role->id}", ['permissions' => []])->assertForbidden();
            $this->deleteJson("/api/v1/roles/{$role->id}")->assertForbidden();
        }
        $this->getJson("/api/v1/roles/{$roleB->id}")->assertForbidden();
        $this->assertNotContains($roleB->id, collect($this->getJson('/api/v1/roles')->assertOk()->json('data'))->pluck('id'));
        // The organization field is ignored for organization administrators.
        $this->postJson('/api/v1/roles', ['name' => 'Sneaky', 'organization_id' => $this->orgB->id])
            ->assertCreated()->assertJsonPath('data.organization_id', $this->orgA->id);

        $viewer = $this->member($this->orgA, 'Viewer');
        $this->actingAs($viewer, 'sanctum')->patchJson("/api/v1/roles/{$ownRole->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->deleteJson("/api/v1/roles/{$ownRole->id}")->assertForbidden();
    }

    public function test_permission_assigner_cannot_rename_and_role_editor_cannot_assign_permissions(): void
    {
        $role = $this->customRole($this->orgA, 'A Role');
        $assigner = $this->member($this->orgA)->givePermissionTo(['permissions.assign', 'dashboard.view']);
        $editor = $this->member($this->orgA)->givePermissionTo(['roles.update', 'leads.view']);

        $this->actingAs($assigner, 'sanctum')->patchJson("/api/v1/roles/{$role->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($assigner, 'sanctum')->patchJson("/api/v1/roles/{$role->id}", ['permissions' => []])->assertOk();
        $this->actingAs($editor, 'sanctum')->patchJson("/api/v1/roles/{$role->id}", ['permissions' => ['leads.view']])->assertForbidden();
        $this->actingAs($editor, 'sanctum')->patchJson("/api/v1/roles/{$role->id}", ['name' => 'Renamed'])->assertOk();
    }

    public function test_resynchronizing_keeps_custom_changes_and_restores_super_admin(): void
    {
        $sales = $this->systemRole('Sales Manager');
        $sales->revokePermissionTo('leads.export');
        $sales->update(['description' => 'Our own words']);
        $superRole = $this->systemRole(PermissionRegistry::SUPER_ADMIN_ROLE);
        $superRole->revokePermissionTo('leads.export');

        app(PermissionSynchronizer::class)->sync();

        $this->assertFalse($sales->fresh()->hasPermissionTo('leads.export'));
        $this->assertSame('Our own words', $sales->fresh()->description);
        $this->assertTrue($superRole->fresh()->hasPermissionTo('leads.export'));
    }

    /** Stands in for a new module: its permission is in the code but has no database row yet. */
    public function test_a_permission_without_a_database_row_works_for_super_admin_at_once(): void
    {
        Permission::query()->where('name', 'leads.export')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $role = $this->customRole($this->orgA, 'Exporter');

        $this->actingAs($this->super, 'sanctum');
        $this->assertContains('leads.export', $this->getJson('/api/v1/auth/me')->assertOk()->json('data.user.permissions'));
        $this->assertTrue($this->super->fresh()->can('leads.export'));
        $this->patchJson("/api/v1/roles/{$role->id}", ['permissions' => ['leads.export']])->assertOk();

        $this->assertTrue($role->fresh()->hasPermissionTo('leads.export'));
        // The default roles that list the new permission receive it as well.
        $this->assertTrue($this->systemRole('Sales Manager')->hasPermissionTo('leads.export'));
        $this->assertTrue($this->systemRole(PermissionRegistry::ORG_ADMIN_ROLE)->hasPermissionTo('leads.export'));
        $this->assertFalse($this->systemRole('Viewer')->hasPermissionTo('leads.export'));
    }

    public function test_final_super_admin_stays_protected(): void
    {
        User::role(PermissionRegistry::SUPER_ADMIN_ROLE)->where('id', '!=', $this->super->id)->update(['status' => UserStatus::Inactive->value]);

        $this->actingAs($this->super, 'sanctum')->patchJson("/api/v1/users/{$this->super->id}", ['roles' => ['Viewer']])->assertStatus(409);
        $this->actingAs($this->super, 'sanctum')->patchJson("/api/v1/users/{$this->super->id}/status", ['status' => 'inactive'])->assertStatus(409);
        $this->assertTrue($this->super->fresh()->isSuperAdmin());
    }

    public function test_abort_keeps_its_status_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        $this->actingAs($this->member($this->orgA), 'sanctum')->getJson('/api/v1/permissions')
            ->assertForbidden()->assertJsonPath('message', 'You do not have permission to view permissions.');
    }
}
