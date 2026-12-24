<?php

namespace App\Console\Commands;

use App\Actions\CreateOrganizationAction;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\LeadConfigurationSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PrepareE2eCommand extends Command
{
    protected $signature = 'crm:prepare-e2e';
    protected $description = 'Create isolated browser-test fixtures; never permitted on the application database.';

    public function handle(): int
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'crm_e2e_testing') {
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
        $directory = storage_path('app/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/e2e.json', json_encode([
            'email' => $user->email, 'password' => $password, 'organization_id' => $org->id,
        ], JSON_THROW_ON_ERROR));
        $this->info('Isolated fixtures prepared. Credentials written only to ignored testing storage.');
        return self::SUCCESS;
    }
}
