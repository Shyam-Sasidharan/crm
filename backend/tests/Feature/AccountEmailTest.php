<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\EmailDeliveryStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\MailSetting;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AccountActivatedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\TestEmailNotification;
use App\Notifications\UserInvitationNotification;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use App\Services\Mail\MailFailure;
use App\Services\Mail\MailSettings;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountEmailTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'ActivatedPass123';

    private Organization $org;
    private User $admin;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);
        $this->super = User::factory()->create(['organization_id' => null]);
        $this->super->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);
    }

    /** @param array<string, mixed> $values */
    private function server(array $values = []): MailSetting
    {
        return MailSetting::query()->create([
            'enabled' => true, 'provider' => 'custom', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'sender@example.test',
            'password' => 'smtp-test-secret', 'encryption' => 'none', 'from_address' => 'sender@example.test', 'from_name' => 'Axentriq', ...$values,
        ]);
    }

    /** @return array<string, mixed> */
    private function form(array $values = []): array
    {
        return [
            'enabled' => true, 'provider' => 'custom', 'host' => 'smtp.example.test', 'port' => 587, 'username' => 'sender@example.test',
            'password' => 'smtp-test-secret', 'encryption' => 'tls', 'from_address' => 'sender@example.test', 'from_name' => 'Axentriq', ...$values,
        ];
    }

    /** Invites someone through the API and returns the account with the token from the email. @return array{0: User, 1: string} */
    private function invite(string $email = 'new@example.test'): array
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'New Person', 'email' => $email, 'roles' => ['Viewer'], 'send_invitation' => true,
        ])->assertCreated();
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$user, $this->token($user)];
    }

    private function token(User $user): string
    {
        return Notification::sent($user, UserInvitationNotification::class)->last()->token;
    }

    private function accept(string $email, string $token)
    {
        return $this->postJson('/api/v1/auth/accept-invitation', [
            'email' => $email, 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    public function test_only_super_admins_reach_mail_settings(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        $this->getJson('/api/v1/settings/mail')->assertForbidden();
        $this->putJson('/api/v1/settings/mail', $this->form())->assertForbidden();
        $this->postJson('/api/v1/settings/mail/test', ['recipient' => 'a@example.test'])->assertForbidden();
        $this->assertSame(0, MailSetting::query()->count());
    }

    public function test_smtp_password_is_encrypted_and_never_returned_or_audited(): void
    {
        $this->actingAs($this->super, 'sanctum');
        $saved = $this->putJson('/api/v1/settings/mail', $this->form())->assertOk()
            ->assertJsonPath('data.settings.password_set', true)->assertJsonPath('data.source', 'crm');
        $shown = $this->getJson('/api/v1/settings/mail')->assertOk();

        $raw = DB::table('mail_settings')->value('password');
        $this->assertNotSame('smtp-test-secret', $raw);
        $this->assertSame('smtp-test-secret', MailSetting::query()->first()->password);
        $audit = AuditLog::query()->where('action', AuditAction::MailSettingsUpdated->value)->firstOrFail();
        foreach ([$saved->getContent(), $shown->getContent(), $audit->toJson()] as $text) {
            $this->assertStringNotContainsString('smtp-test-secret', $text);
            $this->assertStringNotContainsString(substr($raw, 0, 40), $text);
        }
    }

    public function test_saved_password_is_kept_only_for_the_same_server_and_account(): void
    {
        $this->actingAs($this->super, 'sanctum');
        $this->putJson('/api/v1/settings/mail', $this->form())->assertOk();
        $blank = ['password' => null];
        $this->putJson('/api/v1/settings/mail', $this->form($blank + ['from_name' => 'Renamed']))->assertOk();
        $this->assertSame('smtp-test-secret', MailSetting::query()->first()->password);
        $this->putJson('/api/v1/settings/mail', $this->form($blank + ['host' => 'smtp.elsewhere.test']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/v1/settings/mail', $this->form($blank + ['username' => 'other@example.test']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/v1/settings/mail', $this->form(['encryption' => 'none']))->assertStatus(422)->assertJsonValidationErrors('encryption');
        $this->assertSame(1, MailSetting::query()->count());
    }

    public function test_known_providers_cannot_be_switched_on_without_a_login(): void
    {
        $this->actingAs($this->super, 'sanctum');
        $empty = ['provider' => 'gmail', 'host' => 'smtp.gmail.com', 'username' => null, 'password' => null];
        $this->putJson('/api/v1/settings/mail', $this->form($empty))->assertStatus(422)->assertJsonValidationErrors(['username', 'password']);
        $this->assertSame(0, MailSetting::query()->count());
        $this->putJson('/api/v1/settings/mail', $this->form(['enabled' => false] + $empty))->assertOk();
        $this->putJson('/api/v1/settings/mail', $this->form(['provider' => 'custom'] + $empty))->assertOk();

        // Google displays an app password in four groups.
        $this->putJson('/api/v1/settings/mail', $this->form(['password' => 'abcd efgh ijkl mnop'] + ['username' => 'sender@example.test'] + $empty))->assertOk();
        $this->assertSame('abcdefghijklmnop', MailSetting::query()->first()->password);
    }

    public function test_saved_server_is_used_with_the_chosen_encryption(): void
    {
        $setting = $this->server(['host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls']);
        $mailer = app(MailSettings::class)->mailer();
        $transport = Mail::mailer($mailer)->getSymfonyTransport();
        $this->assertSame('smtp://smtp.example.test:587', (string) $transport);
        $this->assertTrue($transport->isTlsRequired());

        $setting->update(['port' => 465, 'encryption' => 'ssl']);
        $this->assertSame('smtps://smtp.example.test', (string) Mail::mailer(app(MailSettings::class)->mailer())->getSymfonyTransport());

        $setting->update(['enabled' => false]);
        $this->assertSame(config('mail.default'), app(MailSettings::class)->mailer());
    }

    public function test_unreachable_server_keeps_the_user_and_shows_the_failure(): void
    {
        $this->server();
        $created = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'New Person', 'email' => 'new@example.test', 'roles' => ['Viewer'], 'send_invitation' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.last_email.status', 'failed');
        $this->assertStringContainsString('not sent', $created->json('message'));
        $this->assertStringContainsString('could not be reached', $created->json('data.last_email.error'));

        $this->getJson('/api/v1/users?search=new@example.test')->assertOk()->assertJsonPath('data.0.last_email.status', 'failed');
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::UserInvitationFailed->value, 'subject_id' => $created->json('data.id')]);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::UserInvitationSent->value, 'subject_id' => $created->json('data.id')]);

        $viewer = User::factory()->create(['organization_id' => $this->org->id]);
        $viewer->givePermissionTo('users.view');
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/users?search=new@example.test')->assertOk()->assertJsonMissingPath('data.0.last_email');
    }

    public function test_test_email_reports_failure_and_success(): void
    {
        $setting = $this->server();
        $this->actingAs($this->super, 'sanctum')->postJson('/api/v1/settings/mail/test', ['recipient' => 'a@example.test'])->assertStatus(422);
        $this->assertSame('failed', $setting->fresh()->last_test_status);

        Notification::fake();
        $this->postJson('/api/v1/settings/mail/test', ['recipient' => 'a@example.test'])->assertOk()->assertJsonPath('data.settings.last_test_status', 'accepted');
        Notification::assertSentOnDemand(TestEmailNotification::class);
    }

    public function test_without_a_mail_server_nothing_is_reported_as_sent(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'New Person', 'email' => 'new@example.test', 'roles' => ['Viewer'], 'send_invitation' => true,
        ])->assertCreated()->assertJsonPath('data.last_email.status', EmailDeliveryStatus::NotSent->value);
        $this->assertStringContainsString('not set up', $response->json('message'));
    }

    public function test_users_keep_working_before_the_mail_tables_exist(): void
    {
        Notification::fake();
        $this->app->scoped(MailSettings::class, fn () => new class extends MailSettings
        {
            public function ready(): bool
            {
                return false;
            }
        });
        [$user, $token] = $this->invite();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/users')->assertOk();
        $this->accept($user->email, $token)->assertOk();
        $this->actingAs($this->super, 'sanctum')->getJson('/api/v1/settings/mail')->assertOk()->assertJsonPath('data.ready', false);
        $this->putJson('/api/v1/settings/mail', $this->form())->assertStatus(409);
        $this->assertSame(0, EmailDelivery::query()->count());
    }

    public function test_full_activation_then_sign_in_with_the_assigned_role_only(): void
    {
        Notification::fake();
        $this->server();
        [$user, $token] = $this->invite();
        $this->assertSame(UserStatus::Pending, $user->status);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('sent', $user->invitationStatus());

        $this->accept($user->email, $token)->assertOk();
        $user->refresh();
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotNull($user->email_verified_at);
        Notification::assertSentTo($user, AccountActivatedNotification::class);

        $this->accept($user->email, $token)->assertStatus(422);
        Notification::assertSentToTimes($user, AccountActivatedNotification::class, 1);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk()
            ->assertJsonPath('data.user.roles.0.name', 'Viewer');
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_expired_replaced_revoked_and_wrong_links_do_not_activate(): void
    {
        Notification::fake();
        $this->server();
        [$user, $first] = $this->invite();
        $this->accept($user->email, str_repeat('x', 64))->assertStatus(422);

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/users/{$user->id}/resend-invitation")->assertOk();
        $second = $this->token($user);
        $this->accept($user->email, $first)->assertStatus(422);

        $this->travel(49)->hours();
        $this->assertStringContainsString('expired', $this->accept($user->email, $second)->assertStatus(422)->json('message'));
        $this->assertSame('expired', $user->fresh()->invitationStatus());
        $this->travelBack();

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/users/{$user->id}/revoke-invitation")->assertOk()->assertJsonPath('data.invitation_status', 'revoked');
        $this->postJson("/api/v1/users/{$user->id}/revoke-invitation")->assertStatus(409);
        // The limiter allows five attempts per address, so the clock moves on before the last tries.
        $this->travel(6)->minutes();
        $this->accept($user->email, $second)->assertStatus(422);
        $this->assertSame(UserStatus::Pending, $user->fresh()->status);

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/users/{$user->id}/resend-invitation")->assertOk();
        $this->accept($user->email, $this->token($user))->assertOk();
    }

    public function test_administrators_cannot_activate_an_account_that_was_never_set_up(): void
    {
        Notification::fake();
        $this->server();
        [$user, $token] = $this->invite();
        $this->actingAs($this->admin, 'sanctum');
        $this->patchJson("/api/v1/users/{$user->id}/status", ['status' => 'active'])->assertStatus(409);
        $this->patchJson("/api/v1/users/{$user->id}", ['status' => 'active'])->assertStatus(409);

        $this->patchJson("/api/v1/users/{$user->id}/status", ['status' => 'inactive'])->assertOk();
        $this->accept($user->email, $token)->assertStatus(422);
        $this->actingAs($this->admin, 'sanctum');
        $this->patchJson("/api/v1/users/{$user->id}/status", ['status' => 'active'])->assertStatus(409);
        $this->postJson("/api/v1/users/{$user->id}/resend-invitation")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson("/api/v1/users/{$this->super->id}/resend-invitation")->assertForbidden();
    }

    public function test_other_organizations_cannot_manage_an_invitation(): void
    {
        Notification::fake();
        $this->server();
        [$user] = $this->invite();
        $outsider = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $outsider->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);
        $this->actingAs($outsider, 'sanctum');
        foreach (['resend-invitation', 'revoke-invitation', 'resend-verification'] as $path) {
            $this->postJson("/api/v1/users/{$user->id}/{$path}")->assertForbidden();
        }
    }

    public function test_changing_the_address_replaces_the_invitation_and_clears_verification(): void
    {
        Notification::fake();
        $this->server();
        [$user, $old] = $this->invite();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/v1/users/{$user->id}", ['email' => 'right@example.test'])->assertOk();
        // Whoever holds the old email must not be able to use it for the new address.
        $this->accept('right@example.test', $old)->assertStatus(422);
        $this->accept('right@example.test', $this->token($user))->assertOk();

        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/v1/users/{$user->id}", ['email' => 'moved@example.test'])->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.email_verified_at', null);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_account_with_a_given_password_is_active_but_not_verified_until_the_link_is_used(): void
    {
        Notification::fake();
        $this->server();
        $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'Direct Person', 'email' => 'direct@example.test', 'roles' => ['Viewer'], 'send_invitation' => false,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.email_verified_at', null)->json('data.id');
        $user = User::query()->findOrFail($id);
        Notification::assertSentTo($user, WelcomeNotification::class);

        parse_str(parse_url((new WelcomeNotification('Org'))->toMail($user)->viewData['action'][1], PHP_URL_QUERY), $link);
        $path = "/api/v1/auth/verify-email/{$link['id']}/{$link['hash']}";
        $this->getJson("{$path}?expires={$link['expires']}&signature=wrong")->assertForbidden();
        $this->travel(49)->hours();
        $this->getJson("{$path}?expires={$link['expires']}&signature={$link['signature']}")->assertForbidden();
        $this->travelBack();
        $this->getJson("{$path}?expires={$link['expires']}&signature={$link['signature']}")->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertStringContainsString('already verified', $this->getJson("{$path}?expires={$link['expires']}&signature={$link['signature']}")->assertOk()->json('message'));
    }

    public function test_verifying_an_address_does_not_reactivate_an_account(): void
    {
        $user = User::factory()->unverified()->inactive()->create(['organization_id' => $this->org->id]);
        parse_str(parse_url((new VerifyEmailNotification())->toMail($user)->viewData['action'][1], PHP_URL_QUERY), $link);
        $this->getJson("/api/v1/auth/verify-email/{$link['id']}/{$link['hash']}?expires={$link['expires']}&signature={$link['signature']}")->assertOk();
        $this->assertSame(UserStatus::Inactive, $user->fresh()->status);
    }

    public function test_password_reset_answer_is_the_same_when_the_mail_server_is_down(): void
    {
        $this->server();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->admin->email])->assertOk()->json();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->json();
        $this->assertSame($unknown, $known);
        $this->assertSame(EmailDeliveryStatus::Failed, EmailDelivery::query()->where('type', 'password_reset')->firstOrFail()->status);
    }

    public function test_every_template_is_branded_and_escapes_names(): void
    {
        $user = User::factory()->create(['organization_id' => $this->org->id, 'name' => '<b>Eve</b>']);
        $emails = [
            new UserInvitationNotification(str_repeat('a', 64), $this->org->name, 48), new VerifyEmailNotification(),
            new AccountActivatedNotification($this->org->name), new ResetPasswordNotification('token'), new WelcomeNotification($this->org->name),
        ];
        foreach ($emails as $email) {
            $html = (string) $email->toMail($user)->render();
            $this->assertStringContainsString('Axentriq Info Solutions', $html);
            $this->assertStringContainsString('name="viewport"', $html);
            $this->assertStringContainsString('http://localhost:5173/', $html);
            $this->assertStringNotContainsString('<b>Eve</b>', $html);
        }
    }

    public function test_failure_descriptions_never_repeat_the_server_transcript(): void
    {
        foreach ([
            'Failed to authenticate on SMTP server with username "x" using "LOGIN". got code "535", secret-text' => 'username or password (server code 535)',
            'Connection could not be established with host "ssl://smtp.x:465": getaddrinfo failed secret-text' => 'was not found',
            'Unable to connect with STARTTLS. secret-text' => 'secure connection',
            'Connection could not be established with host "ssl://smtp.x:465": refused secret-text' => 'could not be reached',
            'Expected response code "250" but got code "550", with message "secret-text"' => 'rejected the message (server code 550)',
            'Expected response code "250" but got code "530", with message "secret-text"' => 'wants a sign-in before it accepts email (server code 530)',
            'secret-text' => 'could not be sent',
        ] as $raw => $expected) {
            $text = MailFailure::describe(new \RuntimeException($raw));
            $this->assertStringContainsString($expected, $text);
            $this->assertStringNotContainsString('secret-text', $text);
        }
    }
}
