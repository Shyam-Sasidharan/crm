<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadInterest;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class LeadWorkflowTest extends LeadTestCase
{
    public static function invalidLeads(): array
    {
        return [
            'no name' => [['display_name' => null], 'display_name'],
            'no contact' => [['email' => null], 'phone'],
            'bad email' => [['email' => 'nope'], 'email'],
            'bad phone' => [['phone' => 'call me'], 'phone'],
            'script url' => [['website' => 'javascript:alert(1)'], 'website'],
            'budget order' => [['estimated_budget_min' => 500, 'estimated_budget_max' => 100], 'estimated_budget_max'],
            'negative budget' => [['estimated_budget_min' => -1], 'estimated_budget_min'],
            'date order' => [['expected_start_date' => '2026-05-02', 'expected_completion_date' => '2026-05-01'], 'expected_completion_date'],
            'bad currency' => [['budget_currency' => '12'], 'budget_currency'],
        ];
    }

    #[DataProvider('invalidLeads')]
    public function test_invalid_leads_are_rejected(array $data, string $field): void
    {
        $this->api($this->admin, 'POST', '/leads', ['display_name' => 'X', 'email' => 'x@example.test', 'lead_source_id' => $this->source(), ...$data])
            ->assertStatus(422)->assertJsonValidationErrorFor($field);
    }

    public function test_related_records_must_belong_to_the_organization(): void
    {
        $base = ['display_name' => 'X', 'email' => 'x@example.test', 'lead_source_id' => $this->source()];
        $foreignInterest = LeadInterest::query()->where('organization_id', $this->otherOrg->id)->value('id');
        foreach ([['lead_source_id' => $this->source(org: $this->otherOrg)], ['lead_status_id' => $this->statusId('qualified', $this->otherOrg)],
            ['assigned_to' => $this->outsider->id], ['interest_ids' => [$foreignInterest]]] as $foreign) {
            $this->api($this->admin, 'POST', '/leads', [...$base, ...$foreign])->assertStatus(422);
        }
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_full_lead_round_trips_and_edit_keeps_dedicated_fields_protected(): void
    {
        $interests = LeadInterest::query()->where('organization_id', $this->org->id)->limit(2)->pluck('id')->all();
        $id = $this->lead('Full Lead', ['phone' => '98765 43210', 'interest_ids' => $interests, 'assigned_to' => $this->exec->id, 'country_code' => 'in', 'budget_currency' => 'inr',
            'estimated_budget_min' => 1000, 'estimated_budget_max' => 5000, 'attribution' => ['campaign_name' => 'Spring'], 'initial_note' => 'First call']);
        $this->api($this->admin, 'GET', "/leads/$id")->assertOk()->assertJsonPath('data.country_code', 'IN')->assertJsonPath('data.assignee.id', $this->exec->id)
            ->assertJsonCount(2, 'data.interests')->assertJsonPath('data.source_metadata.0.campaign_name', 'Spring')->assertJsonMissingPath('data.assignee.email');
        $this->assertSame('+919876543210', Lead::find($id)->normalized_phone);

        $this->api($this->admin, 'PATCH', "/leads/$id", ['company_name' => 'New Co', 'email' => null, 'interest_ids' => [$interests[0]]])->assertOk()->assertJsonCount(1, 'data.interests');
        $this->assertDatabaseHas('leads', ['id' => $id, 'company_name' => 'New Co', 'email' => null, 'normalized_email' => null]);
        $this->api($this->admin, 'PATCH', "/leads/$id", ['estimated_budget_max' => 10])->assertStatus(422);
        $this->api($this->admin, 'PATCH', "/leads/$id", ['phone' => null])->assertStatus(422);
        foreach (['lead_status_id' => $this->statusId('qualified'), 'priority' => 'urgent', 'assigned_to' => null, 'organization_id' => $this->otherOrg->id, 'qualification_score' => 99] as $key => $value) {
            if ($value !== null) {
                $this->api($this->exec, 'PATCH', "/leads/$id", [$key => $value])->assertStatus(422);
            }
        }
        $log = AuditLog::query()->where('action', AuditAction::LeadUpdated->value)->latest('id')->first();
        $this->assertStringNotContainsString('full-lead@example.test', json_encode($log->old_values));
    }

    public function test_lead_numbers_are_sequential_per_organization(): void
    {
        $year = now('Asia/Kolkata')->format('Y');
        $numbers = array_map(fn ($name) => Lead::find($this->lead($name))->lead_number, ['One', 'Two', 'Three']);
        $this->assertSame(["LD-$year-000001", "LD-$year-000002", "LD-$year-000003"], $numbers);
        $this->assertSame("LD-$year-000001", Lead::find($this->lead('Other', as: $this->outsider))->lead_number);
    }

    public function test_assignment_reassignment_and_unassignment_control_visibility(): void
    {
        $id = $this->lead('Owned');
        $second = $this->person('Sales Executive');
        $this->api($this->exec, 'GET', "/leads/$id")->assertForbidden();
        $assign = fn ($to) => $this->api($this->admin, 'PATCH', "/leads/$id/assignment", ['assigned_to' => $to, 'reason' => 'Region']);

        $assign($this->exec->id)->assertOk();
        $this->api($this->exec, 'GET', "/leads/$id")->assertOk();
        $this->api($this->exec, 'GET', '/leads')->assertJsonPath('meta.total', 1);
        $assign($second->id)->assertOk();
        $this->api($this->exec, 'GET', "/leads/$id")->assertForbidden();
        $this->api($this->exec, 'GET', '/leads')->assertJsonPath('meta.total', 0);
        $assign(null)->assertOk()->assertJsonPath('data.assignee', null);

        $this->api($this->admin, 'GET', "/leads/$id/history")->assertOk()->assertJsonCount(3, 'data.assignments')
            ->assertJsonPath('data.assignments.0.previous_user.name', $second->name)->assertJsonPath('data.assignments.0.assigned_user', null)
            ->assertJsonPath('data.assignments.1.previous_user.name', $this->exec->name)->assertJsonPath('data.assignments.1.assignment_reason', 'Region');
        $this->assertNotEmpty($this->api($this->admin, 'GET', "/leads/$id/history")->json('data.audit'));

        $this->api($this->exec, 'PATCH', "/leads/$id/assignment", ['assigned_to' => $this->exec->id])->assertForbidden();
        $assign($this->outsider->id)->assertStatus(422);
        $assign($this->person('Accountant')->id)->assertStatus(422);
        $second->update(['status' => 'inactive']);
        $assign($second->id)->assertStatus(422);
    }

    public function test_disqualification_and_reopening_need_reasons(): void
    {
        $id = $this->lead('Status');
        $set = fn ($data) => $this->api($this->admin, 'PATCH', "/leads/$id/status", $data);
        $disqualified = $this->statusId('disqualified');
        $set(['lead_status_id' => $disqualified])->assertStatus(422);
        $set(['lead_status_id' => $disqualified, 'disqualification_reason_id' => $this->reason($this->otherOrg)])->assertStatus(422);
        $set(['lead_status_id' => $disqualified, 'disqualification_reason_id' => $this->reason()])->assertOk();
        $set(['lead_status_id' => $this->statusId('contacted')])->assertStatus(422);
        $set(['lead_status_id' => $this->statusId('contacted'), 'reason' => 'Budget approved'])->assertOk();
        $this->assertDatabaseHas('leads', ['id' => $id, 'disqualification_reason_id' => null]);
        $this->api($this->admin, 'GET', "/leads/$id/history")->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.0.previous_status.name', 'Disqualified')->assertJsonPath('data.status_history.0.change_reason', 'Budget approved');
        $set(['lead_status_id' => $this->statusId('qualified', $this->otherOrg)])->assertStatus(422);
    }

    public function test_priority_qualification_and_contact_outcomes_persist(): void
    {
        $id = $this->lead('Qualify');
        $this->api($this->admin, 'PATCH', "/leads/$id/priority", ['priority' => 'urgent'])->assertOk();
        $this->api($this->admin, 'PATCH', "/leads/$id/qualification", ['qualification_score' => 0, 'interest_level' => 'hot', 'requirement_summary' => 'CRM', 'estimated_budget_min' => 10, 'budget_currency' => 'INR'])->assertOk();
        $this->assertDatabaseHas('leads', ['id' => $id, 'priority' => 'urgent', 'qualification_score' => 0, 'interest_level' => 'hot', 'requirement_summary' => 'CRM']);
        $this->api($this->admin, 'PATCH', "/leads/$id/qualification", ['qualification_score' => 101])->assertStatus(422);

        $other = $this->lead('Open ended');
        $qualify = fn ($data) => $this->api($this->admin, 'PATCH', "/leads/$other/qualification", $data);
        $qualify(['estimated_budget_min' => null, 'estimated_budget_max' => 5000, 'expected_start_date' => null, 'expected_completion_date' => '2027-03-01'])->assertOk();
        $qualify(['estimated_budget_min' => 6000])->assertStatus(422);
        $qualify(['expected_start_date' => '2027-04-01'])->assertStatus(422);

        $record = fn ($at) => $this->api($this->admin, 'POST', "/leads/$id/contact-outcomes", ['outcome' => 'no_response', 'contacted_at' => $at]);
        $record('2026-02-10T10:00:00Z')->assertCreated();
        $record('2026-02-01T10:00:00Z')->assertCreated();
        $lead = Lead::find($id);
        $this->assertSame(['2026-02-01', '2026-02-10'], [$lead->first_contacted_at->toDateString(), $lead->last_contacted_at->toDateString()]);
        $record(now()->addDay()->toIso8601String())->assertStatus(422);
        $this->api($this->admin, 'POST', "/leads/$id/contact-outcomes", ['outcome' => 'opened_whatsapp'])->assertStatus(422);
    }

    public function test_notes_can_be_edited_only_by_author_or_manager(): void
    {
        $id = $this->lead('Notes', as: $this->exec);
        $note = $this->api($this->exec, 'POST', "/leads/$id/notes", ['content' => '<script>x</script>Hello'])->assertCreated()->assertJsonPath('data.content', 'xHello')->json('data.id');
        $managerNote = $this->api($this->admin, 'POST', "/leads/$id/notes", ['content' => 'Manager'])->json('data.id');
        $this->travel(5)->seconds();
        $this->api($this->exec, 'PATCH', "/leads/$id/notes/$note", ['content' => 'Edited'])->assertOk();
        $this->api($this->exec, 'PATCH', "/leads/$id/notes/$managerNote", ['content' => 'No'])->assertForbidden();
        $this->api($this->admin, 'PATCH', "/leads/$id/notes/$note", ['content' => 'By manager'])->assertOk();
        $this->api($this->admin, 'PATCH', '/leads/'.$this->lead('Else')."/notes/$note", ['content' => 'x'])->assertNotFound();
        $this->api($this->exec, 'POST', "/leads/$id/notes", ['content' => '<br>'])->assertStatus(422);
        $notes = collect($this->api($this->exec, 'GET', "/leads/$id/notes")->json('data'))->keyBy('id');
        $this->assertTrue($notes[$note]['edited'] && $notes[$note]['can_edit'] && ! $notes[$managerNote]['can_edit'] && ! $notes[$managerNote]['edited']);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::LeadNoteUpdated->value, 'subject_id' => $id]);
    }

    public function test_duplicates_block_creation_until_overridden_with_a_reason(): void
    {
        $id = $this->lead('Original', ['phone' => '+91 98765 43210', 'whatsapp_number' => '+971 50 123 4567']);
        $try = fn ($as, $data) => $this->api($as, 'POST', '/leads', ['display_name' => 'Copy', 'lead_source_id' => $this->source(), ...$data]);
        foreach ([['email' => 'ORIGINAL@example.test'], ['phone' => '098765-43210'], ['alternate_phone' => '00971501234567']] as $same) {
            $try($this->admin, $same)->assertStatus(409)->assertJsonPath('data.matches.0.id', $id)->assertJsonPath('data.can_override', true);
        }
        // Someone who may not see the lead learns only that a match exists.
        $try($this->exec, ['phone' => '9876543210', 'override_duplicate' => true, 'duplicate_override_reason' => 'x'])->assertStatus(409)
            ->assertJsonCount(0, 'data.matches')->assertJsonPath('data.restricted_count', 1)->assertJsonPath('data.can_override', false);
        $this->api($this->exec, 'POST', '/leads/check-duplicates', ['phone' => '9876543210'])->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.restricted_count', 1);
        $this->api($this->outsider, 'POST', '/leads/check-duplicates', ['phone' => '9876543210'])->assertJsonPath('meta.restricted_count', 0);

        $try($this->admin, ['phone' => '9876543210', 'override_duplicate' => true])->assertStatus(422);
        $copy = $try($this->admin, ['phone' => '9876543210', 'override_duplicate' => true, 'duplicate_override_reason' => 'Shared office line'])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::LeadDuplicateOverride->value, 'subject_id' => $copy]);
        $this->api($this->admin, 'PATCH', "/leads/$copy", ['email' => 'original@example.test'])->assertStatus(409);
        $this->api($this->admin, 'PATCH', "/leads/$copy", ['company_name' => 'Unrelated edit'])->assertOk();

        $external = ['external_source' => 'meta', 'external_lead_id' => '00123'];
        $try($this->admin, ['email' => 'e1@example.test', ...$external])->assertCreated();
        $try($this->admin, ['email' => 'e2@example.test', ...$external, 'override_duplicate' => true, 'duplicate_override_reason' => 'x'])->assertStatus(409)->assertJsonPath('data.can_override', false);
    }

    public function test_archive_and_restore_keep_history_and_control_counts(): void
    {
        $id = $this->lead('Archive');
        $this->api($this->admin, 'POST', "/leads/$id/notes", ['content' => 'Keep me']);
        $this->api($this->exec, 'POST', "/leads/$id/archive")->assertForbidden();
        $this->api($this->admin, 'POST', "/leads/$id/archive", ['reason' => 'Old'])->assertOk();
        $this->api($this->admin, 'GET', '/leads')->assertJsonPath('meta.total', 0);
        $this->api($this->admin, 'GET', '/leads?archived=1')->assertJsonPath('meta.total', 1);
        $this->api($this->admin, 'GET', '/leads/dashboard/summary')->assertJsonPath('data.metrics.total_active', 0);
        $this->api($this->admin, 'POST', "/leads/$id/restore")->assertOk()->assertJsonPath('data.archived_at', null);
        $this->api($this->admin, 'GET', "/leads/$id/notes")->assertJsonCount(1, 'data');
        $this->api($this->admin, 'GET', '/leads/dashboard/summary')->assertJsonPath('data.metrics.total_active', 1);
    }

    public function test_archived_leads_cannot_be_changed_until_restored(): void
    {
        $id = $this->lead('Archived Person');
        $this->api($this->admin, 'POST', "/leads/{$id}/archive")->assertOk();
        foreach ([['PATCH', '', ['city' => 'Kochi']], ['PATCH', '/assignment', ['assigned_to' => null]], ['PATCH', '/status', ['lead_status_id' => $this->statusId('qualified')]], ['PATCH', '/priority', ['priority' => 'high']],
            ['PATCH', '/qualification', ['qualification_score' => 5]], ['POST', '/notes', ['content' => 'x']], ['POST', '/contact-outcomes', ['outcome' => 'interested']]] as [$method, $path, $data]) {
            $this->api($this->admin, $method, "/leads/{$id}{$path}", $data)->assertStatus(409);
        }
        $this->api($this->admin, 'POST', "/leads/{$id}/restore")->assertOk();
        $this->api($this->admin, 'PATCH', "/leads/{$id}", ['city' => 'Kochi'])->assertOk();
    }

    public function test_bulk_actions_report_each_result_and_enforce_each_permission(): void
    {
        $ids = [$this->lead('B1'), $this->lead('B2'), $this->lead('B3')];
        $foreign = $this->lead('Foreign', as: $this->outsider);
        $this->api($this->admin, 'POST', "/leads/{$ids[2]}/archive");
        $bulk = fn ($op, $data, $as = null) => $this->api($as ?? $this->admin, 'POST', "/leads/bulk/$op", $data);

        $bulk('priority', ['lead_ids' => [...$ids, $foreign], 'priority' => 'high'])->assertOk()->assertJsonPath('data.affected', 2)->assertJsonPath('data.skipped_count', 1)->assertJsonPath('data.failed_count', 1);
        $this->assertSame('medium', Lead::find($foreign)->priority);
        $bulk('assign', ['lead_ids' => $ids, 'assigned_to' => $this->exec->id])->assertJsonPath('data.affected', 2);
        $this->assertDatabaseHas('lead_assignments', ['lead_id' => $ids[0], 'assigned_user_id' => $this->exec->id, 'assignment_reason' => 'Bulk assignment']);
        $bulk('assign', ['lead_ids' => [$ids[0]], 'assigned_to' => null])->assertJsonPath('data.affected', 1);
        $bulk('assign', ['lead_ids' => [$ids[0]], 'assigned_to' => $this->outsider->id])->assertJsonPath('data.failed_count', 1);
        $bulk('status', ['lead_ids' => [$ids[0]], 'lead_status_id' => $this->statusId('disqualified')])->assertJsonPath('data.affected', 0)->assertJsonPath('data.failed_count', 1);
        $bulk('status', ['lead_ids' => [$ids[0]], 'lead_status_id' => $this->statusId('qualified')])->assertJsonPath('data.affected', 1);
        $this->assertDatabaseHas('lead_status_history', ['lead_id' => $ids[0], 'new_status_id' => $this->statusId('qualified')]);
        $bulk('priority', ['lead_ids' => $ids], $this->exec)->assertForbidden();

        $limited = $this->person('Viewer');
        $limited->givePermissionTo('leads.bulk');
        $bulk('archive', ['lead_ids' => $ids], $limited)->assertForbidden();
        // The filter decides the scope of "all matching", exactly as in the list.
        $bulk('archive', ['select_all' => true, 'filters' => ['search' => 'B2']])->assertJsonPath('data.affected', 1);
        $this->assertNotNull(Lead::find($ids[1])->archived_at);
        $this->assertNull(Lead::find($ids[0])->archived_at);
    }

    public function test_filters_combine_and_use_the_organization_timezone(): void
    {
        $match = $this->lead('Match', ['phone' => '+919876500000', 'priority' => 'urgent', 'interest_level' => 'hot', 'city' => 'Pune', 'estimated_budget_min' => 100, 'budget_currency' => 'INR']);
        $foreignCurrency = $this->lead('Dirham', ['estimated_budget_min' => 100, 'budget_currency' => 'AED', 'priority' => 'low']);
        // 20:00 UTC on 1 March is already 2 March in Kolkata.
        Lead::query()->whereKey($match)->update(['created_at' => '2026-03-01 20:00:00', 'last_contacted_at' => '2026-03-05 20:00:00']);
        $total = fn (string $query) => $this->api($this->admin, 'GET', "/leads?$query")->assertOk()->json('meta.total');

        $this->assertSame([0, 1], [$total('created_from=2026-03-01&created_to=2026-03-01'), $total('created_from=2026-03-02&created_to=2026-03-02')]);
        $this->assertSame([1, 0], [$total('contacted_from=2026-03-06&contacted_to=2026-03-06'), $total('contacted_to=2026-03-05')]);
        $this->assertSame([1, 1], [$total('budget_min=50'), $total('budget_min=50&budget_currency=AED')]);
        $this->assertSame([1, 0], [$total('priority=urgent&interest_level=hot&city=Pune&search=98765'), $total('priority=low&city=Pune')]);
        $this->assertSame([0, 1], [$total('search=%25'), $total('search=098765+00000')]);
        $this->assertSame([2, 0], [$total('unassigned=1'), $total('mine=1')]);
        $this->assertSame([$match, $foreignCurrency], array_column($this->api($this->admin, 'GET', '/leads?sort=priority&direction=desc')->json('data'), 'id'));
        $this->api($this->admin, 'GET', '/leads?created_from=nonsense')->assertStatus(422);
    }

    public function test_dashboard_figures_match_known_data(): void
    {
        Carbon::setTestNow('2026-06-15 06:00:00');
        $a = $this->lead('A', ['assigned_to' => $this->exec->id]);
        $b = $this->lead('B', ['assigned_to' => $this->exec->id]);
        $c = $this->lead('C');
        $d = $this->lead('D');
        $this->api($this->admin, 'PATCH', "/leads/$a/status", ['lead_status_id' => $this->statusId('qualified')])->assertOk();
        $this->api($this->admin, 'PATCH', "/leads/$c/status", ['lead_status_id' => $this->statusId('disqualified'), 'disqualification_reason_id' => $this->reason()])->assertOk();
        $this->api($this->exec, 'POST', "/leads/$a/contact-outcomes", ['outcome' => 'interested'])->assertCreated();
        Lead::query()->whereKey($d)->update(['created_at' => '2026-05-01 00:00:00']);
        $this->lead('Foreign', as: $this->outsider);

        $data = $this->api($this->admin, 'GET', '/leads/dashboard/summary?from=2026-06-15&to=2026-06-15')->assertOk()->json('data');
        $this->assertEquals(['total_active' => 3, 'new' => 1, 'assigned' => 2, 'unassigned' => 1, 'contacted' => 1, 'qualified' => 1, 'on_hold' => 0, 'disqualified' => 1, 'qualification_rate' => 33.3], $data['metrics']);
        $this->assertSame([['date' => '2026-06-15', 'total' => 3]], $data['trend']);
        $this->assertSame([['id' => $this->exec->id, 'name' => $this->exec->name, 'currently_assigned' => 2, 'new_assignments' => 2, 'contacted' => 1, 'qualified' => 1, 'disqualified' => 0, 'uncontacted' => 1]], $data['staff_performance']);
        $this->assertSame(3, array_sum(array_column($data['by_status'], 'total')));
        $all = $this->api($this->admin, 'GET', '/leads/dashboard/summary')->json('data.metrics.total_active');
        $this->assertSame([4, 4], [$all, $this->api($this->admin, 'GET', '/dashboard/summary')->json('data.lead_metrics.total_active')]);
        $this->api($this->exec, 'GET', '/leads/dashboard/summary')->assertJsonPath('data.metrics.total_active', 2);
        $this->api($this->person('Accountant'), 'GET', '/leads/dashboard/summary')->assertForbidden();
        $this->assertNull($this->api($this->person('Accountant'), 'GET', '/dashboard/summary')->json('data.lead_metrics'));
        $this->api($this->person('Viewer'), 'GET', '/leads/dashboard/summary')->assertJsonPath('data.metrics.qualification_rate', 0);
    }

    public function test_another_organization_cannot_reach_a_lead_by_any_route(): void
    {
        $id = $this->lead('Private');
        foreach ([['GET', ''], ['PATCH', ''], ['PATCH', '/assignment'], ['PATCH', '/status'], ['PATCH', '/priority'], ['PATCH', '/qualification'], ['POST', '/archive'], ['POST', '/restore'],
            ['GET', '/notes'], ['POST', '/notes'], ['POST', '/contact-outcomes'], ['GET', '/history']] as [$method, $path]) {
            $this->api($this->outsider, $method, "/leads/$id$path")->assertNotFound();
        }
        $this->api($this->outsider, 'GET', '/leads?search=Private')->assertJsonPath('meta.total', 0);
        $this->api($this->outsider, 'GET', '/leads?organization_id='.$this->org->id)->assertForbidden();
        $this->assertStringNotContainsString('Private', $this->actingAs($this->outsider, 'sanctum')->get("/api/v1/leads/export?ids[]=$id")->streamedContent());
        $this->api($this->person('Accountant'), 'GET', '/leads')->assertForbidden();
        $viewer = $this->person('Viewer');
        $this->api($viewer, 'POST', '/leads', ['display_name' => 'x', 'email' => 'v@example.test', 'lead_source_id' => $this->source()])->assertForbidden();
    }
}
