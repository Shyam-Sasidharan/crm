<?php

namespace Database\Seeders;

use App\Actions\CreateOrganizationAction;
use App\Models\Organization;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;

class DefaultOrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $name = config('crm.default_organization_name');
        if (! $name) {
            return;
        }
        $organization = Organization::where('name', $name)->first();
        if (! $organization) {
            $organization = app(CreateOrganizationAction::class)->execute(['name' => $name]);
        }
        app(SettingsService::class)->seedDefaults($organization);
    }
}
