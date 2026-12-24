<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class SettingsProfileDashboardAuditTest extends TestCase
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

    public function test_organization_settings_persist_and_return_defaults(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/settings', [
                'general' => [
                    'name' => 'Updated Corp',
                    'email' => 'contact@updatedcorp.in',
                ],
                'regional' => [
                    'country' => 'IN',
                    'state' => 'Maharashtra',
                    'timezone' => 'Asia/Kolkata',
                    'currency' => 'INR',
                    'date_format' => 'Y-m-d',
                    'time_format' => 'H:i',
                    'financial_year_start_month' => 4,
                ],
                'preferences' => [
                    'default_pagination_size' => 25,
                    'app_display_name' => 'Updated CRM',
                    'theme' => 'dark',
                ],
            ])->assertOk()
            ->assertJsonPath('data.general.name', 'Updated Corp')
            ->assertJsonPath('data.regional.date_format', 'Y-m-d')
            ->assertJsonPath('data.preferences.default_pagination_size', 25)
            ->assertJsonPath('data.preferences.theme', 'dark');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.regional.state', 'Maharashtra');
    }

    public function test_profile_update_cannot_escalate_roles_or_status(): void
    {
        $viewer = User::factory()->create(['organization_id' => $this->org->id]);
        $viewer->assignRole('Viewer');

        $this->actingAs($viewer, 'sanctum')
            ->patchJson('/api/v1/profile', [
                'name' => 'Updated Viewer',
                'phone' => '+91 9876500000',
                'status' => 'inactive',
                'roles' => [PermissionRegistry::SUPER_ADMIN_ROLE],
                'organization_id' => 9999,
            ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Viewer')
            ->assertJsonPath('data.status', 'active');

        $viewer->refresh();
        $this->assertFalse($viewer->isSuperAdmin());
        $this->assertEquals($this->org->id, $viewer->organization_id);
    }

    public function test_avatar_upload_accepts_images_and_rejects_svg(): void
    {
        Storage::fake('public');

        $validImage = UploadedFile::fake()->image('avatar.png', 200, 200);
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/profile/avatar', ['image' => $validImage])
            ->assertOk();

        $this->assertNotNull($this->admin->fresh()->avatar_path);
        Storage::disk('public')->assertExists($this->admin->fresh()->avatar_path);

        $svgFile = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/profile/avatar', ['image' => $svgFile])
            ->assertStatus(422);
    }

    public function test_dashboard_summary_returns_real_database_metrics(): void
    {
        User::factory()->count(2)->create(['organization_id' => $this->org->id]);
        User::factory()->inactive()->create(['organization_id' => $this->org->id]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.metrics.total_users', 4)
            ->assertJsonPath('data.metrics.active_users', 3)
            ->assertJsonPath('data.metrics.inactive_users', 1)
            ->assertJsonPath('data.organization_stats', null);

        $super = User::factory()->create(['organization_id' => null]);
        $super->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.organization_stats.total', 1);
    }

    public function test_audit_logs_are_immutable(): void
    {
        $log = app(AuditLogger::class)->log(
            action: AuditAction::SettingsUpdated,
            actor: $this->admin,
            organizationId: $this->org->id,
        );

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_create_admin_command_and_seeder_idempotency(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertEquals(
            count(PermissionRegistry::defaultRoles()),
            \App\Models\Role::query()->whereNull('organization_id')->count()
        );

        $this->artisan('crm:create-admin', [
            '--name' => 'CLI Super Admin',
            '--email' => 'cli-admin@example.com',
            '--password' => 'UltraSecurePass123',
            '--organization' => 'Provisioned Org',
            '--role' => 'Super Admin',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'cli-admin@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->isSuperAdmin());
    }

    public function test_private_admin_prompt_and_default_organization_seeder(): void
    {
        $this->seed(\Database\Seeders\DefaultOrganizationSeeder::class);
        $this->seed(\Database\Seeders\DefaultOrganizationSeeder::class);
        $this->assertSame(1, Organization::where('name', 'Axentriq Info Solutions')->count());
        $this->artisan('crm:create-admin', [
            '--name' => 'Private Test Administrator',
            '--email' => 'private-admin@example.test',
            '--organization' => 'Axentriq Info Solutions',
        ])->expectsQuestion('Password (min 12 chars, mixed case & numbers)', 'PrivateTestPassword123')
            ->assertSuccessful();
        $user = User::where('email', 'private-admin@example.test')->firstOrFail();
        $this->assertTrue($user->isActive());
        $this->assertTrue($user->isSuperAdmin());
        $this->assertSame('Axentriq Info Solutions', $user->organization->name);
    }
}
