<?php

namespace App\Console\Commands;

use App\Actions\CreateOrganizationAction;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\Organization;
use App\Support\IsolatedDatabase;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\LeadConfigurationSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class PrepareE2eCommand extends Command
{
    protected $signature = 'crm:prepare-e2e';
    protected $description = 'Create isolated browser-test fixtures; never permitted on the application database.';

    public function handle(): int
    {
        if (! IsolatedDatabase::isBrowserDatabase()) {
            $this->error('Requires APP_ENV=testing and MySQL database crm_e2e_testing.');
            return self::FAILURE;
        }
        $this->call('db:seed', ['--class' => RolePermissionSeeder::class]);
        $this->call('db:seed', ['--class' => LeadConfigurationSeeder::class]);
        $suffix = Str::lower(Str::random(12));
        $password = Str::random(32).'Aa1';
        $org = app(CreateOrganizationAction::class)->execute(['name' => 'Browser Test '.$suffix]);
        $user = User::create([
            'name' => 'Browser Administrator', 'email' => "admin-{$suffix}@example.test",
            'organization_id' => $org->id, 'password' => $password,
            'status' => UserStatus::Active, 'email_verified_at' => now(),
        ]);
        $user->assignRole(PermissionRegistry::SUPER_ADMIN_ROLE);
        $other = app(CreateOrganizationAction::class)->execute(['name' => 'Browser Other '.$suffix]);
        $people = [
            'manager' => $this->person('Mira Manager', 'Sales Manager', $org, $suffix),
            'seller' => $this->person('Sam Seller', 'Sales Executive', $org, $suffix),
            'colleague' => $this->person('Chris Colleague', 'Sales Executive', $org, $suffix),
            'viewer' => $this->person('Vic Viewer', 'Viewer', $org, $suffix),
            'outsider' => $this->person('Olive Outsider', PermissionRegistry::ORG_ADMIN_ROLE, $other, $suffix),
        ];
        $directory = storage_path('app/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/e2e.json', json_encode([
            'email' => $user->email, 'password' => $password, 'organization_id' => $org->id, 'people' => $people,
        ], JSON_THROW_ON_ERROR));
        $this->info('Isolated fixtures prepared. Credentials written only to ignored testing storage.');
        return self::SUCCESS;
    }

    /** @return array{id: int, name: string, email: string, password: string} */
    private function person(string $name, string $role, Organization $org, string $suffix): array
    {
        $password = Str::random(32).'Aa1';
        $email = Str::slug($name)."-{$suffix}@example.test";
        $user = User::create(['name' => $name, 'email' => $email, 'organization_id' => $org->id, 'password' => $password, 'status' => UserStatus::Active, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return ['id' => $user->id, 'name' => $name, 'email' => $email, 'password' => $password];
    }
}
