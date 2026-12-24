<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);
    }

    public function test_admin_can_create_list_filter_update_and_deactivate_users(): void
    {
        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Priya Sharma',
                'email' => 'priya@example.com',
                'phone' => '+91 9000011111',
                'roles' => ['Sales Manager'],
                'send_invitation' => false,
                'password' => 'SecurePass1234',
                'password_confirmation' => 'SecurePass1234',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.email', 'priya@example.com');

        $userId = $createRes->json('data.id');

        // Duplicate email validation
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Duplicate',
                'email' => 'priya@example.com',
                'roles' => ['Viewer'],
                'send_invitation' => false,
                'password' => 'SecurePass1234',
                'password_confirmation' => 'SecurePass1234',
            ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');

        // Search and role filter
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/users?search=Priya&role=Sales%20Manager')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);

        // Update user
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/users/{$userId}", [
                'name' => 'Priya Nair',
                'roles' => ['Viewer'],
            ])->assertOk()
            ->assertJsonPath('data.name', 'Priya Nair')
            ->assertJsonPath('data.roles.0.name', 'Viewer');

        // Deactivate user
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/users/{$userId}/status", [
                'status' => UserStatus::Inactive->value,
            ])->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::UserStatusChanged->value,
            'subject_id' => $userId,
        ]);
    }

    public function test_admin_cannot_deactivate_self_or_final_org_admin(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/users/{$this->admin->id}/status", [
                'status' => UserStatus::Inactive->value,
            ])->assertStatus(409);

        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);

        // Final org admin cannot be deactivated even by Super Admin
        $this->actingAs($superAdmin, 'sanctum')
            ->patchJson("/api/v1/users/{$this->admin->id}/status", [
                'status' => UserStatus::Inactive->value,
            ])->assertStatus(409);
    }

    public function test_final_super_admin_cannot_be_deactivated_or_stripped(): void
    {
        $super1 = User::factory()->create(['organization_id' => null]);
        $super1->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);

        $this->actingAs($super1, 'sanctum')
            ->patchJson("/api/v1/users/{$super1->id}/status", [
                'status' => UserStatus::Inactive->value,
            ])->assertStatus(409);

        $this->actingAs($super1, 'sanctum')
            ->patchJson("/api/v1/users/{$super1->id}", [
                'roles' => ['Viewer'],
            ])->assertStatus(409);
    }

    public function test_user_editor_cannot_bypass_status_permission_through_update(): void
    {
        $editor = User::factory()->create(['organization_id' => $this->org->id]);
        $editor->givePermissionTo('users.update');
        $target = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($editor, 'sanctum')
            ->patchJson("/api/v1/users/{$target->id}", ['status' => 'inactive'])
            ->assertForbidden();
        $this->assertSame(UserStatus::Active, $target->fresh()->status);
    }

    public function test_final_admin_cannot_be_made_pending_or_transferred(): void
    {
        $super = User::factory()->create(['organization_id' => null]);
        $super->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);
        $other = Organization::factory()->create();

        $this->actingAs($super, 'sanctum')
            ->patchJson("/api/v1/users/{$this->admin->id}", ['status' => UserStatus::Pending->value])
            ->assertStatus(409);
        $this->actingAs($super, 'sanctum')
            ->patchJson("/api/v1/users/{$this->admin->id}", [
                'organization_id' => $other->id,
                'roles' => [PermissionRegistry::ORG_ADMIN_ROLE],
            ])->assertStatus(409);
        $this->assertSame($this->org->id, $this->admin->fresh()->organization_id);
    }
}
