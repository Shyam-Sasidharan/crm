<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RbacAndIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $orgA;
    private Organization $orgB;
    private User $adminA;
    private User $userB;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->orgA = Organization::factory()->create(['name' => 'Org Alpha']);
        $this->orgB = Organization::factory()->create(['name' => 'Org Beta']);

        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->adminA->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);

        $this->userB = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->userB->assignRole('Viewer');

        $this->superAdmin = User::factory()->create(['organization_id' => null]);
        $this->superAdmin->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);
    }

    public function test_critical_admin_permissions_cannot_be_removed(): void
    {
        $role = Role::where('name', PermissionRegistry::ORG_ADMIN_ROLE)->firstOrFail();
        $this->actingAs($this->superAdmin, 'sanctum')
            ->patchJson("/api/v1/roles/{$role->id}", ['permissions' => []])
            ->assertStatus(409);
        $this->assertTrue($role->fresh()->hasPermissionTo('users.assign_roles'));
    }

    public function test_mysql_rejects_duplicate_global_role_names(): void
    {
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        \Illuminate\Support\Facades\DB::table('roles')->insert([
            'organization_id' => null,
            'name' => PermissionRegistry::SUPER_ADMIN_ROLE,
            'guard_name' => 'web', 'scope' => 'platform', 'is_system' => true,
        ]);
    }

    public function test_role_creation_requires_permission_assignment_authority(): void
    {
        $creator = User::factory()->create(['organization_id' => $this->orgA->id]);
        $creator->givePermissionTo(['roles.create', 'dashboard.view']);
        $this->actingAs($creator, 'sanctum')->postJson('/api/v1/roles', [
            'name' => 'Unauthorized grant',
            'permissions' => ['dashboard.view'],
        ])->assertForbidden();
    }

    public function test_org_admin_can_create_update_and_delete_custom_role(): void
    {
        $createRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/roles', [
                'name' => 'Team Lead',
                'description' => 'Leads team operations',
                'permissions' => ['dashboard.view', 'users.view', 'profile.view'],
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Team Lead');

        $roleId = $createRes->json('data.id');

        $this->actingAs($this->adminA, 'sanctum')
            ->patchJson("/api/v1/roles/{$roleId}", [
                'permissions' => ['dashboard.view', 'users.view', 'settings.view'],
            ])->assertOk()
            ->assertJsonFragment(['settings.view']);

        // Cannot delete when assigned to a user
        $member = User::factory()->create(['organization_id' => $this->orgA->id]);
        $member->assignRole(Role::findOrFail($roleId));

        $this->actingAs($this->adminA, 'sanctum')
            ->deleteJson("/api/v1/roles/{$roleId}")
            ->assertStatus(409);

        // Unassign then delete succeeds
        $member->syncRoles(['Viewer']);
        $this->actingAs($this->adminA, 'sanctum')
            ->deleteJson("/api/v1/roles/{$roleId}")
            ->assertOk();
    }

    public function test_privilege_escalation_attempts_are_blocked(): void
    {
        // Org Admin cannot assign Super Admin role
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Fake Super',
                'email' => 'fakesuper@example.com',
                'roles' => [PermissionRegistry::SUPER_ADMIN_ROLE],
                'send_invitation' => false,
                'password' => 'SecurePass1234',
                'password_confirmation' => 'SecurePass1234',
            ])->assertStatus(403);

        // Org Admin cannot grant platform-only permission to custom role
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/roles', [
                'name' => 'Escalated Role',
                'permissions' => ['organizations.create'],
            ])->assertStatus(409);

        // Viewer cannot access admin endpoints
        $viewer = User::factory()->create(['organization_id' => $this->orgA->id]);
        $viewer->assignRole('Viewer');

        $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/users')
            ->assertStatus(403);

        $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/roles')
            ->assertStatus(403);

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/roles', ['name' => 'Rogue'])
            ->assertStatus(403);
    }

    public function test_cross_organization_access_is_strictly_isolated(): void
    {
        // Org Admin A cannot view Org B user
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/v1/users/{$this->userB->id}")
            ->assertStatus(403);

        // Org Admin A cannot spoof X-Organization-Id header for Org B
        $this->actingAs($this->adminA, 'sanctum')
            ->withHeader('X-Organization-Id', (string) $this->orgB->id)
            ->getJson('/api/v1/users')
            ->assertStatus(403);

        // Org Admin A cannot view or update Org B
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/v1/organizations/{$this->orgB->id}")
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->patchJson("/api/v1/organizations/{$this->orgB->id}", ['name' => 'Hacked'])
            ->assertStatus(403);

        // Super Admin CAN view both organizations and create new ones
        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/v1/organizations')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/v1/organizations', [
                'name' => 'Org Gamma',
                'country' => 'IN',
                'timezone' => 'Asia/Kolkata',
                'currency' => 'INR',
            ])->assertStatus(201)
            ->assertJsonPath('data.name', 'Org Gamma');
    }
}
