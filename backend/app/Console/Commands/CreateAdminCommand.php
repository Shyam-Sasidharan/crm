<?php

namespace App\Console\Commands;

use App\Actions\CreateOrganizationAction;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdminCommand extends Command
{
    protected $signature = 'crm:create-admin
                            {--name= : Full name of the administrator}
                            {--email= : Email address of the administrator}
                            {--password= : Password (minimum 12 characters, mixed case & numbers; omit to prompt securely)}
                            {--organization= : Optional organization name to create/attach}
                            {--role=Super Admin : Role to assign (Super Admin or Organization Admin)}';

    protected $description = 'Securely provision a CRM administrator account.';

    public function handle(CreateOrganizationAction $createOrg): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Administrator full name'));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Administrator email address'))));
        $role = (string) $this->option('role');
        $orgName = $this->option('organization');

        if (! in_array($role, [PermissionRegistry::SUPER_ADMIN_ROLE, PermissionRegistry::ORG_ADMIN_ROLE], true)) {
            $this->error('Role must be either "Super Admin" or "Organization Admin".');

            return self::FAILURE;
        }

        $password = $this->option('password') ?: $this->secret('Password (min 12 chars, mixed case & numbers)');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error("A user with email {$email} already exists.");

            return self::FAILURE;
        }

        $organizationId = null;
        if (! empty($orgName)) {
            $org = Organization::query()->where('name', $orgName)->first();
            if (! $org) {
                $org = $createOrg->execute(['name' => (string) $orgName]);
                $this->info("Created organization: {$org->name} (ID: {$org->id})");
            }
            $organizationId = $org->id;
        } elseif ($role === PermissionRegistry::ORG_ADMIN_ROLE) {
            $org = Organization::query()->orderBy('id')->first();
            if (! $org) {
                $this->error('Organization Admin requires an organization. Provide --organization="Your Company".');

                return self::FAILURE;
            }
            $organizationId = $org->id;
        }

        $user = User::query()->create([
            'organization_id' => $organizationId,
            'name' => $name,
            'email' => $email,
            'password' => (string) $password,
            'status' => UserStatus::Active->value,
            'email_verified_at' => now(),
        ]);

        $user->assignRole($role);

        $this->info("Administrator account created successfully ({$user->email}, role: {$role}).");

        return self::SUCCESS;
    }
}
