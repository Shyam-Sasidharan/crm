<?php

namespace Tests\Feature;

use App\Models\LeadDisqualificationReason;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\LeadConfigurationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class LeadTestCase extends TestCase
{
    use DatabaseTransactions;

    protected Organization $org;
    protected Organization $otherOrg;
    protected User $admin;
    protected User $exec;
    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        [$this->org, $this->otherOrg] = [Organization::factory()->create(), Organization::factory()->create()];
        $this->seed(LeadConfigurationSeeder::class);
        $this->admin = $this->person(PermissionRegistry::ORG_ADMIN_ROLE);
        $this->exec = $this->person('Sales Executive');
        $this->outsider = $this->person(PermissionRegistry::ORG_ADMIN_ROLE, $this->otherOrg);
    }

    protected function person(string $role, ?Organization $org = null): User
    {
        $user = User::factory()->create(['organization_id' => ($org ?? $this->org)->id]);
        $user->assignRole($role);

        return $user;
    }

    protected function api(User $as, string $method, string $path, array $data = []): TestResponse
    {
        return $this->actingAs($as, 'sanctum')->json($method, '/api/v1'.$path, $data);
    }

    protected function source(string $slug = 'manual-entry', ?Organization $org = null): int
    {
        return LeadSource::query()->where('organization_id', ($org ?? $this->org)->id)->where('slug', $slug)->value('id');
    }

    protected function statusId(string $slug, ?Organization $org = null): int
    {
        return LeadStatus::query()->where('organization_id', ($org ?? $this->org)->id)->where('slug', $slug)->value('id');
    }

    protected function reason(?Organization $org = null): int
    {
        return LeadDisqualificationReason::query()->where('organization_id', ($org ?? $this->org)->id)->value('id');
    }

    protected function lead(string $name, array $data = [], ?User $as = null): int
    {
        $as ??= $this->admin;
        $response = $this->api($as, 'POST', '/leads', ['display_name' => $name, 'email' => strtolower(str_replace(' ', '-', $name)).'@example.test',
            'lead_source_id' => $this->source(org: $as->organization), ...$data]);
        $response->assertCreated();

        return $response->json('data.id');
    }
}
