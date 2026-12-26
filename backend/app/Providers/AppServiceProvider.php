<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use App\Services\OrganizationContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        \Illuminate\Database\Connection::resolverFor('mysql', static fn ($pdo, $database, $prefix, $config) =>
            new \App\Support\MySqlConnection($pdo, $database, $prefix, $config));
        $this->app->scoped(OrganizationContext::class, fn () => new OrganizationContext());
        $this->app->scoped(\App\Services\Mail\MailSettings::class);
    }

    public function boot(): void
    {
        // Private test mailbox, enabled only for the dedicated browser-test database.
        if (app()->environment('testing') && config('database.default') === 'mysql'
            && config('database.connections.mysql.database') === 'crm_e2e_testing') {
            \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSent::class, function ($event) {
                if ($event->notification instanceof \App\Notifications\UserInvitationNotification) {
                    $directory = storage_path('app/testing');
                    if (! is_dir($directory)) mkdir($directory, 0700, true);
                    file_put_contents($directory.'/invitation-'.hash('sha256', $event->notifiable->email).'.json', json_encode([
                        'token' => $event->notification->token,
                    ], JSON_THROW_ON_ERROR));
                }
            });
        }
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        // Super Admin passes all gate checks explicitly.
        Gate::before(function (User $user, string $ability) {
            return $user->isSuperAdmin() ? true : null;
        });

        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));
            $maxAttempts = (int) config('crm.auth.login_max_attempts', 5);
            $decaySeconds = (int) config('crm.auth.login_decay_seconds', 60);

            return Limit::perSecond($maxAttempts, $decaySeconds)->by($email.'|'.$request->ip());
        });

        // Per administrator, so nobody can flood a mailbox or the mail server.
        RateLimiter::for('account-email', fn (Request $request) => Limit::perMinute(20)->by('account-email|'.$request->user()?->id));

        RateLimiter::for('password-reset', function (Request $request) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinutes(5, 5)->by($email.'|'.$request->ip());
        });
    }
}
