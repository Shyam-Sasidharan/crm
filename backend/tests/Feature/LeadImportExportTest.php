<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadSourceMetadata;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\TestWith;

class LeadImportExportTest extends LeadTestCase
{
    private const META = [
        ['id', 'created_time', 'ad_id', 'ad_name', 'adset_id', 'adset_name', 'campaign_id', 'campaign_name', 'form_id', 'form_name', 'is_organic', 'platform', 'what_software_do_you_need?', 'full_name', 'email', 'phone_number', 'city', 'lead_status'],
        ['l:900719925474099312', '2026-02-03T23:30:00+05:30', 'ag:120210000000000001', 'Ad A', 'as:120210000000000002', 'Set A', 'c:120210000000000003', 'CRM Campaign', 'f:0012345', 'CRM Form', 'false', 'ig', 'custom_crm', 'Meta Person', 'meta@example.test', 'p:+919876543210', 'Pune', 'CREATED'],
        ['l:900719925474099313', '2026-02-04T10:00:00-05:00', '', '', '', '', '', '', 'f:0012345', 'CRM Form', 'true', 'fb', 'erp', 'Organic Person', 'organic@example.test', 'p:+971501234567', 'Dubai', 'CREATED'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function file(array $rows, string $format): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-test-');
        if ($format === 'xlsx') {
            $book = new Spreadsheet();
            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    is_string($value) ? $book->getActiveSheet()->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING) : $book->getActiveSheet()->setCellValue([$c + 1, $r + 1], $value);
                }
            }
            (new Xlsx($book))->save($path);
        } else {
            $handle = fopen($path, 'w');
            foreach ($rows as $row) {
                fputcsv($handle, $row, $format === 'utf16' ? "\t" : ',', '"', '');
            }
            fclose($handle);
            if ($format === 'utf16') {
                file_put_contents($path, "\xFF\xFE".mb_convert_encoding(file_get_contents($path), 'UTF-16LE', 'UTF-8'));
            }
        }

        return new UploadedFile($path, 'leads.'.($format === 'xlsx' ? 'xlsx' : 'csv'), null, null, true);
    }

    private function preview(array $rows, string $format = 'csv', $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin, 'sanctum')->post('/api/v1/leads/import/preview', ['file' => $this->file($rows, $format)], ['Accept' => 'application/json']);
    }

    private function import(array $rows, string $policy = 'skip', string $format = 'csv', array $mapping = []): TestResponse
    {
        $batch = $this->preview($rows, $format)->assertOk()->json('data.batch_id');

        return $this->api($this->admin, 'POST', '/leads/import/confirm', ['batch_id' => $batch, 'duplicate_policy' => $policy, ...($mapping ? ['mapping' => $mapping] : [])]);
    }

    #[TestWith(['csv'])]
    #[TestWith(['xlsx'])]
    #[TestWith(['utf16'])]
    public function test_meta_lead_form_files_keep_identifiers_and_attribution(string $format): void
    {
        $this->preview(self::META, $format)->assertOk()->assertJsonPath('data.valid_rows', 2)->assertJsonPath('data.mapping.adset_id', 'ad_set_id')
            ->assertJsonPath('data.mapping.what_software_do_you_need?', 'custom_requirement');
        $this->assertSame(0, Lead::query()->count(), 'A preview must not create leads.');
        $this->import(self::META, 'skip', $format)->assertOk()->assertJsonPath('data.imported', 2);

        $lead = Lead::query()->where('email', 'meta@example.test')->with(['source', 'status'])->firstOrFail();
        $this->assertSame(['900719925474099312', 'meta', '+919876543210', 'Instagram Ads', 'New', 'What software do you need: custom crm'],
            [$lead->external_lead_id, $lead->external_source, $lead->phone, $lead->source->name, $lead->status->name, $lead->requirement_summary]);
        $meta = LeadSourceMetadata::query()->where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame(['120210000000000001', '120210000000000002', '120210000000000003', '0012345', 'instagram', 'paid', '2026-02-03 18:00:00'],
            [$meta->ad_id, $meta->ad_set_id, $meta->campaign_id, $meta->form_id, $meta->platform, $meta->attribution_type, $meta->original_submission_at->toDateTimeString()]);
        $this->assertSame('2026-02-03T23:30:00+05:30', $meta->sanitized_metadata['created_time']);
        $organic = Lead::query()->where('email', 'organic@example.test')->with(['source', 'sourceMetadata'])->firstOrFail();
        $this->assertSame(['Facebook Organic', 'organic'], [$organic->source->name, $organic->sourceMetadata[0]->attribution_type]);

        foreach (['skip', 'create'] as $policy) {
            $this->import(self::META, $policy, $format)->assertJsonPath('data.imported', 0)->assertJsonPath('data.skipped', 2);
        }
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_duplicate_policies(): void
    {
        $id = $this->lead('Existing', ['email' => 'dup@example.test', 'city' => 'Mumbai', 'company_name' => 'Old']);
        $rows = [['full_name', 'email', 'city', 'company_name'], ['Existing', 'DUP@example.test', '', 'Updated Co'], ['Twice', 'twice@example.test', '', ''], ['Twice again', 'twice@example.test', '', '']];
        $this->preview($rows)->assertJsonPath('data.possible_duplicates', 2);
        $this->import($rows)->assertJsonPath('data.skipped', 2)->assertJsonPath('data.imported', 1);
        $this->import($rows, 'update')->assertJsonPath('data.updated', 3)->assertJsonPath('data.imported', 0);
        $this->assertDatabaseHas('leads', ['id' => $id, 'company_name' => 'Updated Co', 'city' => 'Mumbai']);
        $this->import(array_slice($rows, 0, 2), 'create')->assertJsonPath('data.imported', 1);

        $importer = $this->person('Sales Executive');
        $importer->givePermissionTo('leads.import');
        $batch = $this->preview($rows, as: $importer)->json('data.batch_id');
        $this->api($importer, 'POST', '/leads/import/confirm', ['batch_id' => $batch, 'duplicate_policy' => 'create'])->assertForbidden();
        // Matching leads this person cannot see are neither changed nor described.
        $this->api($importer, 'POST', '/leads/import/confirm', ['batch_id' => $batch, 'duplicate_policy' => 'update'])->assertOk()->assertJsonPath('data.updated', 0)->assertJsonPath('data.skipped', 3);
    }

    public function test_mapping_cannot_write_protected_fields(): void
    {
        $rows = [['full_name', 'email', 'x'], ['A', 'a@example.test', (string) $this->otherOrg->id]];
        $batch = $this->preview($rows)->json('data.batch_id');
        foreach (['organization_id', 'assigned_to', 'created_by', 'archived_at', 'lead_number', 'lead_status_id'] as $target) {
            $this->api($this->admin, 'POST', '/leads/import/confirm', ['batch_id' => $batch, 'mapping' => ['full_name' => 'display_name', 'email' => 'email', 'x' => $target]])->assertStatus(422);
        }
        $this->api($this->admin, 'POST', '/leads/import/validate', ['batch_id' => $batch, 'mapping' => ['full_name' => 'email', 'email' => 'email']])->assertStatus(422);
        $this->api($this->admin, 'POST', '/leads/import/validate', ['batch_id' => $batch, 'mapping' => ['x' => 'display_name']])->assertOk()->assertJsonPath('data.invalid_rows', 1);
        $this->api($this->outsider, 'POST', '/leads/import/confirm', ['batch_id' => $batch])->assertNotFound();
        $this->assertSame(0, Lead::query()->count());
        $this->api($this->admin, 'POST', '/leads/import/confirm', ['batch_id' => $batch, 'mapping' => ['full_name' => 'display_name', 'email' => 'email']])->assertOk()->assertJsonPath('data.imported', 1);
    }

    public function test_invalid_rows_are_reported_with_their_file_row_number(): void
    {
        $rows = [['full_name', 'email', 'phone_number', 'lead_source', 'priority', 'website'], ['Good', 'good@example.test', '', 'website enquiry', 'HIGH', ''], ['', '', '', '', '', ''],
            ['Bad mail', 'nope', '', '', '', ''], ['No contact', '', '', '', '', ''], ['Bad source', 's@example.test', '', 'Nowhere', '', ''], ['Bad site', 'w@example.test', '', '', '', 'javascript:x'], ['=1+1', 'formula@example.test', '', '', '', '']];
        $batch = $this->import($rows)->assertOk()->assertJsonPath('data.imported', 2)->assertJsonPath('data.failed', 4)->json('data.batch_id');
        $this->assertDatabaseHas('leads', ['email' => 'good@example.test', 'priority' => 'high', 'lead_source_id' => $this->source('website-enquiry')]);
        $this->assertSame([4, 5, 6, 7], array_column($this->api($this->admin, 'GET', "/leads/import/$batch/errors")->assertOk()->json('data'), 'row_number'));
        $csv = $this->actingAs($this->admin, 'sanctum')->get("/api/v1/leads/import/$batch/errors?format=csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('Invalid email address.', $csv);
        $this->api($this->outsider, 'GET', "/leads/import/$batch/errors")->assertNotFound();
        $this->api($this->admin, 'GET', '/leads/import')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.failed_rows', 4)->assertJsonMissingPath('data.0.temp_path');
        $this->api($this->outsider, 'GET', '/leads/import')->assertJsonPath('meta.total', 0);
        $this->api($this->exec, 'GET', '/leads/import')->assertForbidden();
        $this->assertNull(LeadImportBatch::find($batch)->temp_path);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_xlsx_numbers_dates_and_formulas_are_read_as_exact_text(): void
    {
        $rows = [['full_name', 'phone_number', 'external_lead_id', 'expected_start_date', 'company_name'], ['Numeric', 919876543210, '000123456789012345678', 46100, 'Plain'], ['Formula', '+919000000001', 'x1', '', '=WEBSERVICE("http://example.test")']];
        $this->import($rows, 'skip', 'xlsx')->assertOk()->assertJsonPath('data.imported', 2);
        $this->assertDatabaseHas('leads', ['display_name' => 'Numeric', 'phone' => '919876543210', 'normalized_phone' => '+919876543210', 'external_lead_id' => '000123456789012345678', 'expected_start_date' => '2026-03-19']);
        $this->assertDatabaseHas('leads', ['display_name' => 'Formula', 'company_name' => '=WEBSERVICE("http://example.test")']);
    }

    public function test_unusable_files_are_refused(): void
    {
        $send = fn (string $content, string $name) => $this->actingAs($this->admin, 'sanctum')->post('/api/v1/leads/import/preview', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertStatus(422);
        $send('', 'empty.csv');
        $send("full_name,email\n", 'header-only.csv');
        $send("PK\x03\x04broken", 'broken.xlsx');
        $send("MZ\0\0\0binary", 'program.csv');
        $send('<?php echo 1;', 'shell.php');
        $send("full_name,email\n".str_repeat("a,a@example.test\n", 10001), 'long.csv');
        $this->assertSame(0, LeadImportBatch::query()->count());
    }

    public function test_exports_follow_the_same_filters_selection_and_visibility_as_the_list(): void
    {
        $mine = $this->lead('Mine Lead', ['phone' => '+919876543210', 'city' => 'Pune', 'external_lead_id' => '00012345678901234567', 'assigned_to' => $this->exec->id]);
        $this->lead('=cmd()', ['city' => 'Delhi']);
        $archived = $this->lead('Gone', ['city' => 'Pune']);
        $this->api($this->admin, 'POST', "/leads/$archived/archive");
        $csv = fn (string $query, $as = null) => array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($this->actingAs($as ?? $this->admin, 'sanctum')->get("/api/v1/leads/export?$query")->assertOk()->streamedContent())));

        $this->assertCount(3, $csv(''));
        $this->assertCount(2, $csv('city=Pune'));
        $this->assertCount(2, $csv('archived=1'));
        $this->assertCount(2, $csv("ids[]=$mine"));
        $this->assertSame("'=cmd()", $csv('city=Delhi')[1][1]);
        $this->exec->givePermissionTo('leads.export');
        $this->assertCount(2, $csv('', $this->exec));

        $path = tempnam(sys_get_temp_dir(), 'crm-xlsx-');
        file_put_contents($path, $this->actingAs($this->admin, 'sanctum')->get('/api/v1/leads/export?format=xlsx&city=Pune')->assertOk()->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame([2, '+919876543210', '00012345678901234567'], [$sheet->getHighestRow(), $sheet->getCell('E2')->getValue(), $sheet->getCell('J2')->getValue()]);
        $this->api($this->person('Viewer'), 'GET', '/leads/export')->assertForbidden();
    }

    public function test_templates_can_be_imported_unchanged(): void
    {
        foreach (['csv', 'xlsx'] as $format) {
            $path = tempnam(sys_get_temp_dir(), 'crm-template-');
            file_put_contents($path, $this->actingAs($this->admin, 'sanctum')->get("/api/v1/leads/import/template/$format")->assertOk()->streamedContent());
            $this->actingAs($this->admin, 'sanctum')->post('/api/v1/leads/import/preview', ['file' => new UploadedFile($path, "t.$format", null, null, true)], ['Accept' => 'application/json'])
                ->assertOk()->assertJsonPath('data.valid_rows', 1)->assertJsonPath('data.sample.0.phone', '+919000000000');
        }
        $this->api($this->exec, 'GET', '/leads/import/template/csv')->assertForbidden();
    }
}
