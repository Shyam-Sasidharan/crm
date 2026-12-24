<?php

namespace Database\Seeders;

use App\Actions\CreateOrganizationAction;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $this->call(DefaultOrganizationSeeder::class);
        $this->call(LeadConfigurationSeeder::class);

        // Optional local development organization (explicitly opt-in via env)
        if (! app()->environment('production') && config('crm.seed.dev_org')) {
            $orgName = (string) config('crm.seed.dev_org_name', 'Acme CRM Workspace');
            $organization = Organization::query()->where('name', $orgName)->first();

            if (! $organization) {
                $organization = app(CreateOrganizationAction::class)->execute([
                    'name' => $orgName,
                    'country' => config('crm.defaults.country'),
                    'state' => config('crm.defaults.state'),
                    'timezone' => config('crm.defaults.timezone'),
                    'currency' => config('crm.defaults.currency'),
                ]);
            }

            // Optional development administrator (only when credentials supplied via env)
            $email = config('crm.seed.dev_admin_email');
            $password = config('crm.seed.dev_admin_password');
            if (! empty($email) && ! empty($password)) {
                $admin = User::query()->firstOrCreate(
                    ['email' => mb_strtolower(trim((string) $email))],
                    [
                        'organization_id' => $organization->id,
                        'name' => (string) config('crm.seed.dev_admin_name', 'Platform Admin'),
                        'password' => (string) $password,
                        'status' => UserStatus::Active->value,
                        'email_verified_at' => now(),
                    ]
                );

                if (! $admin->hasRole(PermissionRegistry::SUPER_ADMIN_ROLE)) {
                    $admin->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);
                }
            }
        }
    }
}
