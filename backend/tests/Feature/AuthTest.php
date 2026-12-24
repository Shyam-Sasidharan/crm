<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->org = Organization::factory()->create();
    }

    public function test_user_can_login_with_valid_credentials_and_records_audit_log(): void
    {
        $user = User::factory()->create([
            'organization_id' => $this->org->id,
            'email' => 'alice@example.com',
            'password' => Hash::make('StrongPass123!'),
            'status' => UserStatus::Active->value,
        ]);
        $user->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'alice@example.com',
            'password' => 'StrongPass123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'alice@example.com')
            ->assertJsonMissingPath('data.user.password');

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::AuthLoginSucceeded->value,
            'user_id' => $user->id,
        ]);
    }

    public function test_invalid_login_returns_generic_error_and_logs_failed_attempt(): void
    {
        User::factory()->create([
            'organization_id' => $this->org->id,
            'email' => 'alice@example.com',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'alice@example.com',
            'password' => 'WrongPassword123',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'These credentials do not match our records.');

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::AuthLoginFailed->value,
        ]);

        $log = AuditLog::query()->where('action', AuditAction::AuthLoginFailed->value)->first();
        $this->assertArrayNotHasKey('password', $log->new_values ?? []);
    }

    public function test_deactivated_user_cannot_login(): void
    {
        User::factory()->inactive()->create([
            'organization_id' => $this->org->id,
            'email' => 'inactive@example.com',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@example.com',
            'password' => 'StrongPass123!',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_login_rate_limiting_returns_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'ratelimit@example.com',
                'password' => 'WrongPass1234',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ratelimit@example.com',
            'password' => 'WrongPass1234',
        ])->assertStatus(429);
    }

    public function test_unauthenticated_access_is_rejected(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->getJson('/api/v1/users')->assertStatus(401);
        $this->getJson('/api/v1/dashboard/summary')->assertStatus(401);
    }

    public function test_authenticated_user_can_get_me_and_logout(): void
    {
        $user = User::factory()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Viewer');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonFragment(['dashboard.view']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::AuthLogout->value,
            'user_id' => $user->id,
        ]);
    }

    public function test_deactivated_user_is_denied_on_active_middleware(): void
    {
        $user = User::factory()->inactive()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Viewer');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/dashboard/summary')
            ->assertStatus(403);
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'organization_id' => $this->org->id,
            'email' => 'reset@example.com',
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'reset@example.com',
        ])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'reset@example.com',
            'token' => $token,
            'password' => 'NewStrongPass99',
            'password_confirmation' => 'NewStrongPass99',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewStrongPass99', $user->fresh()->password));
    }

    public function test_change_password_requires_current_password_and_logs_safely(): void
    {
        $user = User::factory()->create([
            'organization_id' => $this->org->id,
            'password' => Hash::make('OldStrongPass12'),
        ]);
        $user->assignRole('Viewer');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'WrongCurrent12',
                'password' => 'BrandNewPass123',
                'password_confirmation' => 'BrandNewPass123',
            ])->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldStrongPass12',
                'password' => 'BrandNewPass123',
                'password_confirmation' => 'BrandNewPass123',
            ])->assertOk();

        $this->assertTrue(Hash::check('BrandNewPass123', $user->fresh()->password));
        $log = AuditLog::query()->where('action', AuditAction::AuthPasswordChanged->value)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->new_values);
    }

    public function test_email_verification_via_signed_url(): void
    {
        $user = User::factory()->unverified()->create(['organization_id' => $this->org->id]);

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->getJson($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_inactive_user_cannot_reactivate_using_an_old_invitation(): void
    {
        $token = 'test-only-invitation-token';
        $user = User::factory()->create([
            'organization_id' => $this->org->id,
            'status' => UserStatus::Inactive,
            'invitation_token_hash' => hash('sha256', $token),
            'invitation_expires_at' => now()->addHour(),
        ]);

        $this->postJson('/api/v1/auth/accept-invitation', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ActivatedPass123',
            'password_confirmation' => 'ActivatedPass123',
        ])->assertStatus(422);
        $this->assertSame(UserStatus::Inactive, $user->fresh()->status);
    }

    public function test_user_invitation_and_account_activation_flow(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['organization_id' => $this->org->id]);
        $admin->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);

        $createRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Invited User',
                'email' => 'invited@example.com',
                'phone' => '+91 9876543210',
                'roles' => ['Sales Executive'],
                'send_invitation' => true,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');

        $invited = User::query()->where('email', 'invited@example.com')->firstOrFail();

        $capturedToken = null;
        Notification::assertSentTo($invited, UserInvitationNotification::class, function ($notification) use (&$capturedToken) {
            $capturedToken = $notification->token;

            return true;
        });

        $this->assertNotNull($capturedToken);

        $this->postJson('/api/v1/auth/accept-invitation', [
            'email' => 'invited@example.com',
            'token' => $capturedToken,
            'password' => 'ActivatedPass123',
            'password_confirmation' => 'ActivatedPass123',
        ])->assertOk();

        $invited->refresh();
        $this->assertEquals(UserStatus::Active, $invited->status);
        $this->assertNotNull($invited->email_verified_at);
        $this->assertNull($invited->invitation_token_hash);
        $this->assertTrue(Hash::check('ActivatedPass123', $invited->password));
    }
}
