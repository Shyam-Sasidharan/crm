<?php

namespace Tests\Feature;

use App\Actions\CreateOrganizationAction;
use App\Actions\SeedLeadConfigurationAction;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use PHPUnit\Framework\Attributes\TestWith;

class LeadConfigurationTest extends LeadTestCase
{
    #[TestWith(['sources'])]
    #[TestWith(['statuses'])]
    #[TestWith(['interests'])]
    #[TestWith(['reasons'])]
    public function test_each_list_can_be_managed(string $type): void
    {
        $id = $this->api($this->admin, 'POST', "/lead-configuration/$type", ['name' => 'Trade Fair', 'color' => '#112233', 'description' => 'Events', 'sort_order' => 3])->assertCreated()->json('data.id');
        $this->api($this->admin, 'POST', "/lead-configuration/$type", ['name' => 'trade fair'])->assertStatus(422);
        $this->api($this->admin, 'PATCH', "/lead-configuration/$type/$id", ['name' => 'Expo', 'is_active' => false])->assertOk()->assertJsonPath('data.name', 'Expo')->assertJsonPath('data.is_active', false);
        $this->api($this->outsider, 'PATCH', "/lead-configuration/$type/$id", ['name' => 'Stolen'])->assertNotFound();
        $this->api($this->exec, 'POST', "/lead-configuration/$type", ['name' => 'Nope'])->assertForbidden();
        $this->assertNotContains($id, array_column($this->api($this->outsider, 'GET', "/lead-configuration/$type")->json('data'), 'id'));
    }

    public function test_inactive_source_keeps_history_but_cannot_be_chosen(): void
    {
        $lead = $this->lead('Kept');
        $this->api($this->admin, 'PATCH', '/lead-configuration/sources/'.$this->source(), ['is_active' => false])->assertOk();
        $this->api($this->admin, 'GET', "/leads/$lead")->assertJsonPath('data.source.name', 'Manual Entry');
        $this->api($this->admin, 'PATCH', "/leads/$lead", ['lead_source_id' => $this->source(), 'city' => 'Pune'])->assertOk();
        $this->api($this->admin, 'POST', '/leads', ['display_name' => 'New', 'email' => 'n@example.test', 'lead_source_id' => $this->source()])->assertStatus(422);
        $this->assertSame(1, collect($this->api($this->admin, 'GET', '/lead-configuration/sources')->json('data'))->firstWhere('id', $this->source())['leads_count']);
    }

    public function test_default_and_system_statuses_are_protected(): void
    {
        $patch = fn (string $slug, array $data) => $this->api($this->admin, 'PATCH', '/lead-configuration/statuses/'.$this->statusId($slug), $data);
        $patch('new', ['is_active' => false])->assertStatus(409);
        $patch('qualified', ['is_active' => false])->assertStatus(409);
        $patch('qualified', ['lifecycle_category' => 'open'])->assertStatus(409);
        $patch('disqualified', ['is_default' => true])->assertStatus(409);
        $patch('assigned', ['is_default' => true])->assertOk();
        $this->assertSame(['assigned'], LeadStatus::query()->where('organization_id', $this->org->id)->where('is_default', true)->pluck('slug')->all());
        $this->assertSame(1, LeadStatus::query()->where('organization_id', $this->otherOrg->id)->where('is_default', true)->count());
        $patch('contacted', ['name' => 'Spoken to'])->assertOk()->assertJsonPath('data.slug', 'contacted');

        app(SeedLeadConfigurationAction::class)->execute($this->org->id);
        $this->assertDatabaseHas('lead_statuses', ['organization_id' => $this->org->id, 'slug' => 'contacted', 'name' => 'Spoken to']);
        $this->assertSame(1, LeadStatus::query()->where('organization_id', $this->org->id)->where('is_default', true)->count());
    }

    public function test_new_organizations_are_ready_for_leads(): void
    {
        $org = app(CreateOrganizationAction::class)->execute(['name' => 'Fresh']);
        $this->assertSame([20, 13], [LeadSource::query()->where('organization_id', $org->id)->count(), LeadStatus::query()->where('organization_id', $org->id)->count()]);
    }

    public function test_assignable_users_are_eligible_and_minimal(): void
    {
        $this->person('Accountant');
        $users = $this->api($this->admin, 'GET', '/leads/assignable-users')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$this->admin->id, $this->exec->id], array_column($users, 'id'));
        $this->assertSame(['id', 'name'], array_keys($users[0]));
        $this->api($this->exec, 'GET', '/leads/assignable-users')->assertJsonCount(1, 'data');
    }
}
