<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Leads\LeadAccess;
use App\Services\Leads\LeadDashboard;
use App\Services\Leads\LeadDuplicateFinder;
use App\Services\Leads\LeadFilters;
use App\Services\Leads\LeadService;
use App\Services\Leads\LeadSpreadsheetWriter;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class LeadController extends Controller
{
    /** Largest number of leads one bulk request may change. */
    private const BULK_LIMIT = 1000;

    private const LIST_RELATIONS = ['source:id,name', 'status:id,name,color,lifecycle_category', 'assignee:id,name', 'interests:id,name'];

    private const BULK_PERMISSIONS = ['assign' => 'leads.assign', 'status' => 'leads.change_status', 'priority' => 'leads.change_priority', 'archive' => 'leads.archive'];

    public function __construct(
        private readonly LeadAccess $access,
        private readonly LeadFilters $filters,
        private readonly LeadService $leads,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request, 'leads.view');
        $filters = $this->filters->validated($request);
        $query = $this->query($actor, $filters)->with(self::LIST_RELATIONS);
        $page = $this->filters->sort($query, $filters)->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return ApiResponse::paginated($page, $page->items(), 'Leads retrieved successfully.');
    }

    public function dashboard(Request $request, LeadDashboard $dashboard): JsonResponse
    {
        $actor = $this->actor($request, 'leads.view');
        $dates = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);

        return ApiResponse::success($dashboard->summary($actor, $this->access->organizationId($actor), $dates['from'] ?? null, $dates['to'] ?? null), 'Lead dashboard retrieved.');
    }

    public function assignableUsers(Request $request): JsonResponse
    {
        $actor = $this->actor($request, 'leads.view');
        $users = $actor->can('leads.assign') || $actor->can('leads.view_all')
            ? $this->access->assignableUsers($this->access->organizationId($actor))
            : [$actor->only(['id', 'name'])];

        return ApiResponse::success($users, 'Assignable users retrieved.');
    }

    public function checkDuplicates(Request $request, LeadDuplicateFinder $duplicates): JsonResponse
    {
        $actor = $this->actor($request, 'leads.create');
        $data = $request->validate(['email' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:50', 'alternate_phone' => 'nullable|string|max:50',
            'whatsapp_number' => 'nullable|string|max:50', 'country_code' => 'nullable|string|size:2', 'external_source' => 'nullable|string|max:80',
            'external_lead_id' => 'nullable|string|max:180', 'except_id' => 'nullable|integer']);
        $org = $this->access->organizationId($actor);
        $result = $duplicates->describe($duplicates->find($data, $org, $data['except_id'] ?? null), $actor, $org);

        return response()->json(['success' => true, 'message' => 'Duplicate check completed.', 'data' => $result['matches'],
            'meta' => ['restricted_count' => $result['restricted_count'], 'can_override' => $actor->can('leads.override_duplicates')]]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->actor($request, 'leads.create');
        $lead = $this->leads->create($this->validated($request, creating: true), $actor, $this->access->organizationId($actor));

        return ApiResponse::created($this->fresh($lead), 'Lead created successfully.');
    }

    public function show(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($this->actor($request), $lead);

        return ApiResponse::success($lead->load([...self::LIST_RELATIONS, 'creator:id,name', 'disqualificationReason:id,name', 'sourceMetadata']), 'Lead retrieved successfully.');
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.update');

        return ApiResponse::success($this->fresh($this->leads->update($lead, $this->validated($request, creating: false), $actor)), 'Lead updated successfully.');
    }

    public function assign(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.assign');
        $data = $request->validate(['assigned_to' => 'present|nullable|integer', 'reason' => 'nullable|string|max:500']);
        $lead = $this->leads->assign($lead, $data['assigned_to'] === null ? null : (int) $data['assigned_to'], $actor, $data['reason'] ?? null);

        return ApiResponse::success($this->fresh($lead), $lead->assigned_to ? 'Lead assigned successfully.' : 'Lead unassigned successfully.');
    }

    public function status(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.change_status');
        $data = $request->validate(['lead_status_id' => 'required|integer', ...$this->statusRules()]);

        return ApiResponse::success($this->fresh($this->leads->changeStatus($lead, (int) $data['lead_status_id'], $actor, $data)), 'Lead status updated successfully.');
    }

    public function priority(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.change_priority');
        $data = $request->validate(['priority' => 'required|in:low,medium,high,urgent']);

        return ApiResponse::success($this->fresh($this->leads->changePriority($lead, $data['priority'], $actor)), 'Lead priority updated successfully.');
    }

    public function qualification(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.qualify');
        $data = $request->validate(['qualification_score' => 'nullable|integer|min:0|max:100', 'interest_level' => 'nullable|in:cold,warm,hot,unknown',
            'requirement_summary' => 'nullable|string|max:10000', 'estimated_budget_min' => 'nullable|numeric|min:0|max:9999999999999',
            'estimated_budget_max' => 'nullable|numeric|min:0|max:9999999999999', 'budget_currency' => 'nullable|alpha|size:3',
            'expected_start_date' => 'nullable|date', 'expected_completion_date' => 'nullable|date', 'decision_maker' => 'nullable|string|max:180']);
        if (array_key_exists('interest_level', $data)) {
            $data['interest_level'] ??= 'unknown';
        }
        $this->leads->checkRanges([...$lead->only(['estimated_budget_min', 'estimated_budget_max', 'expected_start_date', 'expected_completion_date']), ...$data]);
        $old = $lead->only(array_keys($data));
        $lead->update([...$data, 'updated_by' => $actor->id]);
        $this->audit->log(AuditAction::LeadQualificationChanged, $actor, $lead, oldValues: $old, newValues: $data, request: $request);

        return ApiResponse::success($this->fresh($lead), 'Lead qualification updated successfully.');
    }

    public function archive(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.archive');
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $this->leads->setArchived($lead, true, $actor, $data['reason'] ?? null);

        return ApiResponse::success(null, 'Lead archived successfully.');
    }

    public function restore(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.archive');

        return ApiResponse::success($this->fresh($this->leads->setArchived($lead, false, $actor)), 'Lead restored successfully.');
    }

    public function notes(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead);
        $notes = $lead->notes()->with('user:id,name')->latest()->latest('id')->get()->map(fn (LeadNote $note) => [
            ...$note->toArray(), 'edited' => $note->updated_at?->gt($note->created_at) ?? false, 'can_edit' => $this->mayEditNote($actor, $note),
        ]);

        return ApiResponse::success($notes, 'Lead notes retrieved successfully.');
    }

    public function addNote(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.notes');
        $data = $request->validate(['content' => 'required|string|max:10000']);
        $note = $this->leads->noteText($data['content'], 'content', fn (string $text) => $lead->notes()->create(['organization_id' => $lead->organization_id, 'user_id' => $actor->id, 'content' => $text]));
        $this->audit->log(AuditAction::LeadNoteCreated, $actor, $lead, newValues: ['note_id' => $note->id], request: $request);

        return ApiResponse::created($note->load('user:id,name'), 'Lead note added successfully.');
    }

    public function updateNote(Request $request, Lead $lead, LeadNote $note): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.notes');
        abort_unless((int) $note->lead_id === $lead->id, 404);
        abort_unless($this->mayEditNote($actor, $note), 403, 'You can only edit your own notes.');
        $data = $request->validate(['content' => 'required|string|max:10000']);
        $this->leads->noteText($data['content'], 'content', fn (string $text) => tap($note)->update(['content' => $text]));
        if ($note->wasChanged('content')) {
            $this->audit->log(AuditAction::LeadNoteUpdated, $actor, $lead, newValues: ['note_id' => $note->id, 'note_author_id' => $note->user_id], request: $request);
        }

        return ApiResponse::success($note->load('user:id,name'), 'Lead note updated successfully.');
    }

    /** Every outcome records a real attempt, so all of them move the contacted dates. */
    public function contactOutcome(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($actor = $this->actor($request), $lead, 'leads.contact_outcomes');
        $data = $request->validate(['outcome' => 'required|in:contacted_successfully,not_reachable,no_response,callback_requested,interested,not_interested,requirement_collected',
            'notes' => 'nullable|string|max:10000', 'contacted_at' => 'nullable|date|before_or_equal:now']);
        $outcome = DB::transaction(function () use ($lead, $actor, $data, $request) {
            $lead = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $outcome = $lead->contactOutcomes()->create(['organization_id' => $lead->organization_id, 'user_id' => $actor->id, 'outcome' => $data['outcome'],
                'notes' => $this->leads->plain($data['notes'] ?? null), 'contacted_at' => $data['contacted_at'] ?? now()]);
            $at = $outcome->contacted_at;
            $lead->update(['first_contacted_at' => $lead->first_contacted_at?->lt($at) ? $lead->first_contacted_at : $at,
                'last_contacted_at' => $lead->last_contacted_at?->gt($at) ? $lead->last_contacted_at : $at, 'updated_by' => $actor->id]);
            $this->audit->log(AuditAction::LeadContactRecorded, $actor, $lead, newValues: ['outcome' => $outcome->outcome], request: $request);

            return $outcome;
        });

        return ApiResponse::created($outcome, 'Contact outcome recorded successfully.');
    }

    public function history(Request $request, Lead $lead): JsonResponse
    {
        $this->access->authorize($this->actor($request), $lead);

        return ApiResponse::success([
            'status_history' => $lead->statusHistory()->with(['previousStatus:id,name', 'newStatus:id,name', 'changer:id,name'])->latest('created_at')->latest('id')->get(),
            'assignments' => $lead->assignments()->with(['previousUser:id,name', 'assignedUser:id,name', 'assigner:id,name'])->latest('assigned_at')->latest('id')->get(),
            'contact_outcomes' => $lead->contactOutcomes()->with('user:id,name')->latest('contacted_at')->latest('id')->get(),
            'audit' => AuditLog::query()->where('subject_type', $lead->getMorphClass())->where('subject_id', $lead->id)->where('organization_id', $lead->organization_id)
                ->with('user:id,name')->latest('created_at')->latest('id')->limit(200)->get(['id', 'user_id', 'action', 'created_at']),
        ], 'Lead history retrieved successfully.');
    }

    public function bulk(Request $request, string $operation): JsonResponse
    {
        $actor = $this->actor($request, 'leads.bulk');
        abort_unless($actor->can(self::BULK_PERMISSIONS[$operation]), 403, 'You do not have permission to perform this action.');
        $data = $request->validate([
            'lead_ids' => 'required_without:select_all|array|min:1|max:'.self::BULK_LIMIT, 'lead_ids.*' => 'integer|distinct',
            'select_all' => 'nullable|boolean', 'filters' => 'nullable|array',
            ...match ($operation) {
                'assign' => ['assigned_to' => 'present|nullable|integer'],
                'status' => ['lead_status_id' => 'required|integer', ...$this->statusRules()],
                'priority' => ['priority' => 'required|in:low,medium,high,urgent'],
                default => [],
            },
        ]);
        $org = $this->access->organizationId($actor);
        if ($request->boolean('select_all')) {
            $filters = $this->filters->validated(new Request($data['filters'] ?? []));
            $query = $this->query($actor, $filters);
            abort_if((clone $query)->count() > self::BULK_LIMIT, 422, 'More than '.self::BULK_LIMIT.' leads match. Narrow the filters and try again.');
            $ids = $query->orderBy('leads.id')->pluck('leads.id')->all();
        } else {
            $ids = $data['lead_ids'];
        }
        $leads = $this->access->visible(Lead::query()->whereKey($ids), $actor, $org)->with('status')->get()->keyBy('id');

        $affected = 0;
        $skipped = $failed = [];
        foreach ($ids as $id) {
            $lead = $leads[$id] ?? null;
            if (! $lead) {
                $failed[] = ['id' => $id, 'reason' => 'Lead not found or not accessible.'];
                continue;
            }
            $label = ['id' => $id, 'lead_number' => $lead->lead_number];
            if ($lead->archived_at !== null) {
                $skipped[] = [...$label, 'reason' => 'The lead is archived.'];
                continue;
            }
            $already = match ($operation) {
                'assign' => (int) $lead->assigned_to === (int) $data['assigned_to'],
                'status' => (int) $lead->lead_status_id === (int) $data['lead_status_id'],
                'priority' => $lead->priority === $data['priority'],
                default => false,
            };
            if ($already) {
                $skipped[] = [...$label, 'reason' => 'No change was needed.'];
                continue;
            }
            try {
                match ($operation) {
                    'assign' => $this->leads->assign($lead, $data['assigned_to'] === null ? null : (int) $data['assigned_to'], $actor, 'Bulk assignment'),
                    'status' => $this->leads->changeStatus($lead, (int) $data['lead_status_id'], $actor, [...$data, 'reason' => $data['reason'] ?? null]),
                    'priority' => $this->leads->changePriority($lead, $data['priority'], $actor),
                    'archive' => $this->leads->setArchived($lead, true, $actor, 'Bulk archive'),
                };
                $affected++;
            } catch (ValidationException|HttpExceptionInterface $e) {
                $failed[] = [...$label, 'reason' => $e->getMessage()];
            }
        }
        $result = ['affected' => $affected, 'skipped_count' => count($skipped), 'failed_count' => count($failed)];
        $this->audit->log(AuditAction::LeadBulkOperation, $actor, null, newValues: ['operation' => $operation, ...$result], organizationId: $org, request: $request);

        return ApiResponse::success([...$result, 'skipped' => array_slice($skipped, 0, 100), 'failed' => array_slice($failed, 0, 100)], 'Bulk lead operation completed.');
    }

    public function export(Request $request, LeadSpreadsheetWriter $writer): StreamedResponse
    {
        $actor = $this->actor($request, 'leads.export');
        $format = $request->validate(['format' => 'nullable|in:csv,xlsx', 'ids' => 'nullable|array|max:'.self::BULK_LIMIT, 'ids.*' => 'integer'])['format'] ?? 'csv';
        $filters = $this->filters->validated($request);
        $query = $this->query($actor, $filters)->when($request->filled('ids'), fn (Builder $q) => $q->whereKey($request->input('ids')));
        $count = (clone $query)->count();
        abort_if($count > $writer::MAX_ROWS, 422, 'More than '.number_format($writer::MAX_ROWS).' leads match. Narrow the filters and try again.');
        $org = $this->access->organizationId($actor);
        $this->audit->log(AuditAction::LeadExported, $actor, null, newValues: ['format' => $format, 'count' => $count, 'filters' => array_keys($filters),
            'selected' => $request->filled('ids')], organizationId: $org, request: $request);
        $sorted = $this->filters->sort($query, $filters)->with(['source:id,name', 'status:id,name', 'assignee:id,name', 'interests:id,name']);

        return $writer->download($sorted, $format, $this->access->timezone($org));
    }

    /** @param array<string, mixed> $filters */
    private function query(User $actor, array $filters): Builder
    {
        $org = $this->access->organizationId($actor);

        return $this->filters->apply($this->access->visible(Lead::query(), $actor, $org), $filters, $org, $actor->id);
    }

    private function actor(Request $request, ?string $permission = null): User
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_if($permission !== null && ! $actor->can($permission), 403, 'You do not have permission to perform this action.');

        return $actor;
    }

    private function mayEditNote(User $actor, LeadNote $note): bool
    {
        return $actor->can('leads.notes') && ((int) $note->user_id === $actor->id || $actor->can('leads.view_all'));
    }

    private function fresh(Lead $lead): Lead
    {
        return Lead::query()->with([...self::LIST_RELATIONS, 'sourceMetadata'])->findOrFail($lead->id);
    }

    /** @return array<string, string> */
    private function statusRules(): array
    {
        return ['reason' => 'nullable|string|max:500', 'notes' => 'nullable|string|max:10000', 'disqualification_reason_id' => 'nullable|integer', 'disqualification_notes' => 'nullable|string|max:10000'];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $phone = ['nullable', 'string', 'max:50', function (string $attribute, mixed $value, callable $fail): void {
            \App\Services\Leads\LeadNormalizer::isPlausiblePhone($value) || $fail('Enter a valid phone number.');
        }];
        $rules = ['first_name' => 'nullable|string|max:120', 'last_name' => 'nullable|string|max:120', 'display_name' => 'nullable|string|max:240',
            'company_name' => 'nullable|string|max:180', 'designation' => 'nullable|string|max:160', 'email' => 'nullable|email|max:255',
            'phone' => $phone, 'alternate_phone' => $phone, 'whatsapp_number' => $phone, 'website' => 'nullable|url:http,https|max:255',
            'business_type' => 'nullable|string|max:120', 'industry' => 'nullable|string|max:120', 'address' => 'nullable|string|max:5000',
            'city' => 'nullable|string|max:120', 'state' => 'nullable|string|max:120', 'country_code' => 'nullable|alpha|size:2', 'postal_code' => 'nullable|string|max:30',
            'preferred_language' => 'nullable|string|max:20', 'preferred_contact_method' => 'nullable|in:phone,whatsapp,email',
            'lead_source_id' => $creating ? 'required|integer' : 'sometimes|required|integer', 'interest_level' => 'nullable|in:cold,warm,hot,unknown',
            'interest_ids' => 'nullable|array|max:50', 'interest_ids.*' => 'integer', 'requirement_summary' => 'nullable|string|max:10000',
            'estimated_budget_min' => 'nullable|numeric|min:0|max:9999999999999', 'estimated_budget_max' => 'nullable|numeric|min:0|max:9999999999999',
            'budget_currency' => 'nullable|alpha|size:3', 'expected_start_date' => 'nullable|date', 'expected_completion_date' => 'nullable|date',
            'decision_maker' => 'nullable|string|max:180', 'external_source' => 'nullable|string|max:80', 'external_lead_id' => 'nullable|string|max:180',
            'attribution' => 'nullable|array', 'attribution.*' => 'nullable|string|max:180', 'attribution.original_submission_at' => 'nullable|date',
            'override_duplicate' => 'nullable|boolean', 'duplicate_override_reason' => 'nullable|string|max:500'];
        // These have their own permission, history and audit entry, so a general edit must not be able to change them.
        $rules += $creating
            ? ['lead_status_id' => 'nullable|integer', 'priority' => 'nullable|in:low,medium,high,urgent', 'assigned_to' => 'nullable|integer', 'initial_note' => 'nullable|string|max:10000']
            : array_fill_keys(['lead_status_id', 'priority', 'assigned_to', 'qualification_score', 'archived_at', 'organization_id'], 'prohibited');
        $data = $request->validate($rules);
        foreach (['country_code', 'budget_currency'] as $code) {
            if (isset($data[$code])) {
                $data[$code] = strtoupper($data[$code]);
            }
        }
        // These columns have defaults and cannot be null.
        foreach (['priority' => 'medium', 'interest_level' => 'unknown'] as $key => $default) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= $default;
            }
        }
        if ($creating) {
            [$min, $max] = [$data['estimated_budget_min'] ?? null, $data['estimated_budget_max'] ?? null];
            $request->validate(['estimated_budget_max' => $min !== null && $max !== null ? 'gte:estimated_budget_min' : 'nullable',
                'expected_completion_date' => isset($data['expected_start_date']) ? 'nullable|after_or_equal:expected_start_date' : 'nullable']);
        }

        return $data;
    }
}
