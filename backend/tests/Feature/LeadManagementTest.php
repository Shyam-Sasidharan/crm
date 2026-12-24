<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\LeadConfigurationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LeadManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;
    private User $admin;
    private LeadSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->org = Organization::factory()->create();
        $this->seed(LeadConfigurationSeeder::class);
        $this->source = LeadSource::query()->where('organization_id', $this->org->id)->firstOrFail();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);
    }

    public function test_lead_creation_search_assignment_status_and_archive_are_transactional(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads', [
            'display_name' => 'Acme Enquiry',
            'company_name' => 'Acme Ltd',
            'email' => 'Sales@Acme.test',
            'phone' => '+91 90000 11111',
            'lead_source_id' => $this->source->id,
            'priority' => 'high',
            'initial_note' => '<b>Needs CRM</b>',
        ]);

        $response->assertCreated()->assertJsonPath('data.display_name', 'Acme Enquiry');
        $leadId = $response->json('data.id');
        $this->assertDatabaseHas('leads', ['id' => $leadId, 'normalized_email' => 'sales@acme.test', 'normalized_phone' => '+919000011111']);
        $this->assertDatabaseHas('lead_notes', ['lead_id' => $leadId, 'content' => 'Needs CRM']);

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/leads?search=Acme')->assertOk()->assertJsonPath('meta.total', 1);
        $assigned = User::factory()->create(['organization_id' => $this->org->id]);
        $assigned->assignRole('Sales Executive');
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/v1/leads/{$leadId}/assignment", ['assigned_to' => $assigned->id])->assertOk();
        $qualified = LeadStatus::query()->where('organization_id', $this->org->id)->where('slug', 'qualified')->firstOrFail();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/v1/leads/{$leadId}/status", ['lead_status_id' => $qualified->id])->assertOk();
        $this->assertDatabaseHas('lead_status_history', ['lead_id' => $leadId, 'new_status_id' => $qualified->id]);
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/leads/{$leadId}/archive")->assertOk();
        $this->assertNotNull(Lead::find($leadId)?->archived_at);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::LeadArchived->value, 'subject_id' => $leadId]);
    }

    public function test_duplicate_detection_and_organization_isolation(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads', ['display_name'=>'Existing','email'=>'same@example.test','lead_source_id'=>$this->source->id])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads/check-duplicates', ['email'=>'SAME@example.test'])->assertOk()->assertJsonCount(1, 'data');
        $otherOrg = Organization::factory()->create();
        $other = User::factory()->create(['organization_id' => $otherOrg->id]);
        $other->assignRole(PermissionRegistry::ORG_ADMIN_ROLE);
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/leads')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_csv_import_preview_confirm_and_replay_protection(): void
    {
        $csv = "full_name,email,phone_number,company_name,lead_source,external_lead_id\nImported Lead,import@example.test,+971 500001111,Imported Co,Manual Entry,meta-001\n";
        $path = tempnam(sys_get_temp_dir(), 'crm-import-');
        file_put_contents($path, $csv);
        $preview = $this->actingAs($this->admin, 'sanctum')->post('/api/v1/leads/import/preview', [
            'file' => new UploadedFile($path, 'meta.csv', 'text/csv', null, true),
        ], ['Accept' => 'application/json']);
        $preview->assertOk()->assertJsonPath('data.valid_rows', 1);
        $batchId = $preview->json('data.batch_id');
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads/import/confirm', ['batch_id'=>$batchId,'duplicate_policy'=>'skip'])->assertOk()->assertJsonPath('data.imported',1);
        $this->assertDatabaseHas('leads', ['organization_id'=>$this->org->id, 'external_lead_id'=>'meta-001', 'normalized_phone'=>'+971500001111']);
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads/import/confirm', ['batch_id'=>$batchId])->assertStatus(409);
    }

    public function test_xlsx_export_is_readable_and_formula_safe(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads', ['display_name'=>'=Unsafe','email'=>'xlsx@example.test','lead_source_id'=>$this->source->id])->assertCreated();
        $response = $this->actingAs($this->admin, 'sanctum')->get('/api/v1/leads/export?format=xlsx');
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'crm-xlsx-'); file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame("'=Unsafe", $sheet->getCell('B2')->getValue());
    }

    public function test_advanced_filters_are_combined_and_organization_scoped(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads', [
            'display_name' => 'Filtered Lead', 'email' => 'filtered@example.test', 'lead_source_id' => $this->source->id,
            'country_code' => 'IN', 'state' => 'Karnataka', 'city' => 'Bengaluru', 'interest_level' => 'hot',
            'estimated_budget_min' => 100, 'estimated_budget_max' => 500, 'budget_currency' => 'INR',
        ])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/leads', [
            'display_name' => 'Other Lead', 'email' => 'other@example.test', 'lead_source_id' => $this->source->id,
            'country_code' => 'AE', 'state' => 'Dubai', 'city' => 'Dubai', 'interest_level' => 'cold',
            'estimated_budget_min' => 100, 'estimated_budget_max' => 500, 'budget_currency' => 'AED',
        ])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/leads?country_code=IN&state=Karnataka&city=Bengaluru&interest_level=hot&budget_currency=INR&budget_min=200&budget_max=400')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.display_name', 'Filtered Lead');
    }
}
