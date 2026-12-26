<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LeadImportBatch;
use App\Models\LeadImportError;
use App\Services\AuditLogger;
use App\Services\Leads\LeadAccess;
use App\Services\Leads\LeadImportService;
use App\Services\Leads\LeadSpreadsheetReader;
use App\Services\Leads\LeadSpreadsheetWriter;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends Controller
{
    public function __construct(
        private readonly LeadAccess $access,
        private readonly LeadImportService $imports,
        private readonly LeadSpreadsheetReader $reader,
        private readonly AuditLogger $audit,
    ) {}

    /** Reads the file and reports what would happen. No lead is created. */
    public function preview(Request $request): JsonResponse
    {
        $org = $this->allowed($request);
        $request->validate(['file' => 'required|file|extensions:csv,txt,xlsx|max:10240']);
        $this->discardAbandoned($org);
        $upload = $request->file('file');
        $file = $this->reader->read($upload->getRealPath());
        $mapping = $this->imports->suggest($file['headers']);
        $check = $this->imports->check($file, $mapping, $org);
        $path = $upload->storeAs('imports', $upload->hashName(), 'local');
        $batch = LeadImportBatch::query()->create(['organization_id' => $org, 'imported_by' => $request->user()->id, 'original_filename' => mb_substr($upload->getClientOriginalName(), 0, 255),
            'status' => 'previewed', 'temp_path' => $path, ...$this->checkColumns($check, count($file['rows']), $mapping)]);

        return ApiResponse::success($this->report($batch, $file, $mapping, $check), 'Import preview generated.');
    }

    public function validateMapping(Request $request): JsonResponse
    {
        $org = $this->allowed($request);
        $data = $request->validate(['batch_id' => 'required|integer', 'mapping' => 'required|array|max:100']);
        $batch = LeadImportBatch::query()->where('organization_id', $org)->findOrFail($data['batch_id']);
        abort_unless($batch->status === 'previewed', 409, 'This import has already been processed.');
        $file = $this->reader->read($this->path($batch));
        $mapping = $this->imports->checkedMapping($data['mapping'], $file['headers']);
        $check = $this->imports->check($file, $mapping, $org);
        $batch->update($this->checkColumns($check, count($file['rows']), $mapping));

        return ApiResponse::success($this->report($batch, $file, $mapping, $check), 'Import checked.');
    }

    public function confirm(Request $request): JsonResponse
    {
        $org = $this->allowed($request);
        $actor = $request->user();
        abort_unless($actor->can('leads.create'), 403, 'You do not have permission to create leads.');
        $data = $request->validate(['batch_id' => 'required|integer', 'duplicate_policy' => 'nullable|in:skip,update,create', 'mapping' => 'nullable|array|max:100']);
        $policy = $data['duplicate_policy'] ?? 'skip';
        abort_if($policy === 'update' && ! $actor->can('leads.update'), 403, 'You do not have permission to update leads.');
        abort_if($policy === 'create' && ! $actor->can('leads.override_duplicates'), 403, 'You do not have permission to create duplicate leads.');

        $batch = LeadImportBatch::query()->where('organization_id', $org)->findOrFail($data['batch_id']);
        abort_unless($batch->status === 'previewed', 409, 'This import has already been processed.');
        $file = $this->reader->read($this->path($batch));
        $mapping = $this->imports->checkedMapping($data['mapping'] ?? $batch->mapping ?? [], $file['headers']);
        // Only one request can move the batch out of "previewed", so a repeated click cannot import twice.
        $claimed = LeadImportBatch::query()->whereKey($batch->id)->where('status', 'previewed')->update(['status' => 'processing', 'started_at' => now()]);
        abort_unless($claimed === 1, 409, 'This import has already been processed.');
        set_time_limit(300);
        try {
            $counts = $this->imports->run($batch, $file, $mapping, $policy, $actor);
        } catch (\Throwable $e) {
            LeadImportBatch::query()->whereKey($batch->id)->update(['status' => 'failed', 'completed_at' => now(), 'temp_path' => null]);
            throw $e;
        } finally {
            Storage::disk('local')->delete($batch->temp_path);
        }
        $batch->refresh()->update(['status' => 'completed', 'completed_at' => now(), 'temp_path' => null, 'mapping' => $mapping, 'imported_rows' => $counts['imported'],
            'updated_rows' => $counts['updated'], 'duplicate_rows' => $counts['skipped'], 'failed_rows' => $counts['failed']]);
        $this->audit->log(AuditAction::LeadImported, $actor, $batch, newValues: [...$counts, 'duplicate_policy' => $policy], organizationId: $org, request: $request);

        return ApiResponse::success(['batch_id' => $batch->id, ...$counts], 'Lead import completed.');
    }

    public function history(Request $request): JsonResponse
    {
        $page = LeadImportBatch::query()->where('organization_id', $this->allowed($request))->with('importer:id,name')->latest()->latest('id')->paginate(20);

        return ApiResponse::paginated($page, $page->getCollection()->map(fn (LeadImportBatch $batch) => $batch->makeHidden(['temp_path', 'mapping', 'error_summary']))->all(), 'Import history retrieved.');
    }

    public function errors(Request $request, LeadImportBatch $batch, LeadSpreadsheetWriter $writer): JsonResponse|StreamedResponse
    {
        abort_unless((int) $batch->organization_id === $this->allowed($request), 404);
        $query = $batch->errors()->orderBy('row_number');
        if ($request->input('format') === 'csv') {
            $columns = array_keys($query->first()?->sanitized_row_data ?? []);
            $rows = $query->lazy(500)->map(fn (LeadImportError $error) => [$error->row_number, $error->error_message, ...array_map(fn ($c) => $error->sanitized_row_data[$c] ?? '', $columns)]);

            return $writer->stream("import-{$batch->id}-problems", 'csv', ['row_number', 'problem', ...$columns], $rows);
        }
        $page = $query->paginate(100);

        return ApiResponse::paginated($page, $page->items(), 'Import errors retrieved.');
    }

    public function template(Request $request, string $format, LeadSpreadsheetWriter $writer): StreamedResponse
    {
        $this->allowed($request);
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        return $writer->stream('lead-import-template', $format,
            ['full_name', 'email', 'phone_number', 'company_name', 'city', 'country_code', 'lead_source', 'campaign_name', 'external_lead_id', 'requirement_summary'],
            [['Synthetic Example', 'example@example.test', '+919000000000', 'Example Company', 'Bengaluru', 'IN', 'Website Enquiry', 'Example Campaign', 'synthetic-001', 'Example requirement']]);
    }

    private function allowed(Request $request): int
    {
        abort_unless($request->user()->can('leads.import'), 403, 'You do not have permission to import leads.');

        return $this->access->organizationId($request->user());
    }

    private function path(LeadImportBatch $batch): string
    {
        abort_unless($batch->temp_path && Storage::disk('local')->exists($batch->temp_path), 410, 'The import file is no longer available. Upload it again.');

        return Storage::disk('local')->path($batch->temp_path);
    }

    /** Uploaded contact data is not kept for imports nobody confirmed. */
    private function discardAbandoned(int $org): void
    {
        LeadImportBatch::query()->where('organization_id', $org)->where('status', 'previewed')->where('created_at', '<', now()->subDay())->whereNotNull('temp_path')
            ->get()->each(function (LeadImportBatch $batch): void {
                Storage::disk('local')->delete($batch->temp_path);
                $batch->update(['temp_path' => null, 'status' => 'expired']);
            });
    }

    /** @param array<string, mixed> $check @param array<string, string> $mapping @return array<string, mixed> */
    private function checkColumns(array $check, int $total, array $mapping): array
    {
        return ['mapping' => $mapping, 'total_rows' => $total, 'valid_rows' => $check['valid'], 'duplicate_rows' => $check['duplicates'], 'failed_rows' => $check['invalid'],
            'error_summary' => json_encode(['errors' => array_slice($check['errors'], 0, 100)])];
    }

    /** @param array<string, mixed> $file @param array<string, string> $mapping @param array<string, mixed> $check @return array<string, mixed> */
    private function report(LeadImportBatch $batch, array $file, array $mapping, array $check): array
    {
        return ['batch_id' => $batch->id, 'headers' => $file['headers'], 'mapping' => (object) $mapping, 'fields' => LeadImportService::targets(), 'sample' => $check['prepared'],
            'total_rows' => count($file['rows']), 'valid_rows' => $check['valid'], 'invalid_rows' => $check['invalid'], 'possible_duplicates' => $check['duplicates'],
            'errors' => array_slice($check['errors'], 0, 100)];
    }
}
