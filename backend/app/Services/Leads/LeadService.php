<?php

namespace App\Services\Leads;

use App\Enums\AuditAction;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadDisqualificationReason;
use App\Models\LeadInterest;
use App\Models\LeadNote;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Lead changes. Single and bulk actions both come through here so the rules cannot drift apart. */
class LeadService
{
    private const METADATA = ['platform', 'campaign_id', 'campaign_name', 'ad_set_id', 'ad_set_name', 'ad_id', 'ad_name', 'form_id', 'form_name',
        'original_submission_at', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'attribution_type'];

    public function __construct(
        private readonly LeadAccess $access,
        private readonly LeadDuplicateFinder $duplicates,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, int $org): Lead
    {
        return DB::transaction(function () use ($data, $actor, $org): Lead {
            // Serializes numbering and duplicate checks for the organization.
            Organization::query()->whereKey($org)->lockForUpdate()->firstOrFail();
            $data = $this->identified($data);
            $this->activeSource($data['lead_source_id'], $org);
            $status = $this->initialStatus($data['lead_status_id'] ?? null, $actor, $org);
            $assignee = null;
            if (! empty($data['assigned_to'])) {
                abort_unless($actor->can('leads.assign'), 403, 'You do not have permission to assign leads.');
                $assignee = $this->eligibleAssignee((int) $data['assigned_to'], $org);
            }
            $overridden = $this->guardDuplicates($data, $actor, $org);

            $lead = Lead::query()->create([
                ...$this->columns($data), ...$this->normalized($data, $org),
                'organization_id' => $org, 'lead_number' => $this->nextNumber($org), 'lead_status_id' => $status->id,
                'assigned_to' => null, 'created_by' => $actor->id, 'updated_by' => $actor->id,
            ]);
            $this->syncInterests($lead, $data);
            $this->saveMetadata($lead, $data);
            if (! empty($data['initial_note'])) {
                $this->noteText($data['initial_note'], 'initial_note', fn (string $text) => $lead->notes()->create(['organization_id' => $org, 'user_id' => $actor->id, 'content' => $text]));
            }
            $this->audit->log(AuditAction::LeadCreated, $actor, $lead, newValues: ['lead_number' => $lead->lead_number, 'display_name' => $lead->display_name]);
            $this->auditOverride($overridden, $data, $actor, $lead);
            if ($assignee) {
                $this->assign($lead, $assignee->id, $actor, 'Assigned on creation');
            }

            return $lead;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Lead $lead, array $data, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $data, $actor): Lead {
            $org = (int) $lead->organization_id;
            Organization::query()->whereKey($org)->lockForUpdate()->firstOrFail();
            $lead = $this->locked($lead);
            $merged = $this->identified([...$lead->only($lead->getFillable()), ...$data]);
            if (isset($data['lead_source_id']) && (int) $data['lead_source_id'] !== (int) $lead->lead_source_id) {
                $this->activeSource($data['lead_source_id'], $org);
            }
            $this->checkRanges($merged);

            $overridden = [];
            $identity = ['email', 'phone', 'alternate_phone', 'whatsapp_number', 'external_source', 'external_lead_id'];
            $changedIdentity = array_filter($identity, fn (string $key) => array_key_exists($key, $data) && $data[$key] !== $lead->{$key});
            if ($changedIdentity) {
                $overridden = $this->guardDuplicates($merged, $actor, $org, $lead->id);
            }

            $lead->fill([...$this->columns($data), ...$this->normalized($merged, $org), 'display_name' => $merged['display_name'], 'updated_by' => $actor->id]);
            $changed = array_values(array_diff(array_keys($lead->getDirty()), ['updated_by', 'normalized_email', 'normalized_phone']));
            $old = array_intersect_key($lead->getOriginal(), array_flip($changed));
            $lead->save();
            $this->syncInterests($lead, $data);
            $this->saveMetadata($lead, $data);
            if ($changed || array_key_exists('interest_ids', $data)) {
                // Contact details are recorded as changed without copying the private values into the audit log.
                $this->audit->log(AuditAction::LeadUpdated, $actor, $lead, oldValues: $this->redact($old), newValues: $this->redact($lead->only($changed)));
            }
            $this->auditOverride($overridden, $data, $actor, $lead);

            return $lead;
        });
    }

    public function assign(Lead $lead, ?int $userId, User $actor, ?string $reason = null): Lead
    {
        return DB::transaction(function () use ($lead, $userId, $actor, $reason): Lead {
            $lead = $this->locked($lead);
            $previous = $lead->assigned_to;
            if ($userId !== null) {
                $this->eligibleAssignee($userId, (int) $lead->organization_id);
            }
            if ((int) $previous === (int) $userId) {
                return $lead;
            }
            LeadAssignment::query()->create(['organization_id' => $lead->organization_id, 'lead_id' => $lead->id, 'previous_user_id' => $previous,
                'assigned_user_id' => $userId, 'assigned_by' => $actor->id, 'assignment_reason' => $reason, 'assigned_at' => now()]);
            $lead->update(['assigned_to' => $userId, 'assigned_by' => $actor->id, 'assigned_at' => $userId ? now() : null, 'updated_by' => $actor->id]);
            $this->audit->log(AuditAction::LeadAssigned, $actor, $lead, oldValues: ['assigned_to' => $previous], newValues: ['assigned_to' => $userId, 'reason' => $reason]);

            return $lead;
        });
    }

    /** @param array{reason?: ?string, notes?: ?string, disqualification_reason_id?: ?int, disqualification_notes?: ?string} $extra */
    public function changeStatus(Lead $lead, int $statusId, User $actor, array $extra = []): Lead
    {
        return DB::transaction(function () use ($lead, $statusId, $actor, $extra): Lead {
            $lead = $this->locked($lead);
            $org = (int) $lead->organization_id;
            $status = LeadStatus::query()->where('organization_id', $org)->where('is_active', true)->find($statusId)
                ?? throw ValidationException::withMessages(['lead_status_id' => 'Select an active lead status.']);
            $previous = $lead->status;
            if ($previous->id === $status->id) {
                return $lead;
            }
            $disqualifying = $status->lifecycle_category === 'disqualified';
            $reasonId = null;
            if ($disqualifying) {
                $reasonId = LeadDisqualificationReason::query()->where('organization_id', $org)->where('is_active', true)
                    ->whereKey($extra['disqualification_reason_id'] ?? 0)->value('id')
                    ?? throw ValidationException::withMessages(['disqualification_reason_id' => 'A disqualification reason is required.']);
            } elseif ($previous->lifecycle_category === 'disqualified' && trim((string) ($extra['reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['reason' => 'A reason is required to reopen a disqualified lead.']);
            }
            $lead->update(['lead_status_id' => $status->id, 'disqualification_reason_id' => $reasonId,
                'disqualification_notes' => $disqualifying ? $this->plain($extra['disqualification_notes'] ?? null) : null, 'updated_by' => $actor->id]);
            $lead->statusHistory()->create(['organization_id' => $org, 'previous_status_id' => $previous->id, 'new_status_id' => $status->id,
                'changed_by' => $actor->id, 'change_reason' => $extra['reason'] ?? null, 'notes' => $this->plain($extra['notes'] ?? null), 'created_at' => now()]);
            $this->audit->log(AuditAction::LeadStatusChanged, $actor, $lead, oldValues: ['lead_status_id' => $previous->id],
                newValues: ['lead_status_id' => $status->id, 'disqualification_reason_id' => $reasonId, 'reason' => $extra['reason'] ?? null]);

            return $lead->setRelation('status', $status);
        });
    }

    public function changePriority(Lead $lead, string $priority, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $priority, $actor): Lead {
            $lead = $this->locked($lead);
            $old = $lead->priority;
            if ($old !== $priority) {
                $lead->update(['priority' => $priority, 'updated_by' => $actor->id]);
                $this->audit->log(AuditAction::LeadPriorityChanged, $actor, $lead, oldValues: ['priority' => $old], newValues: ['priority' => $priority]);
            }

            return $lead;
        });
    }

    public function setArchived(Lead $lead, bool $archived, User $actor, ?string $reason = null): Lead
    {
        return DB::transaction(function () use ($lead, $archived, $actor, $reason): Lead {
            $lead = $this->locked($lead);
            if (($lead->archived_at !== null) !== $archived) {
                $lead->update(['archived_at' => $archived ? now() : null, 'archived_by' => $archived ? $actor->id : null, 'updated_by' => $actor->id]);
                $this->audit->log($archived ? AuditAction::LeadArchived : AuditAction::LeadRestored, $actor, $lead, newValues: $reason ? ['reason' => $reason] : null);
            }

            return $lead;
        });
    }

    public function nextNumber(int $org): string
    {
        $prefix = 'LD-'.now()->setTimezone($this->access->timezone($org))->format('Y').'-';
        $last = (string) Lead::query()->where('organization_id', $org)->where('lead_number', 'like', $prefix.'%')
            ->orderByRaw('CHAR_LENGTH(lead_number) DESC')->orderByDesc('lead_number')->value('lead_number');

        return $prefix.str_pad((string) ((int) substr($last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $data @return array<string, ?string> */
    public function normalized(array $data, int $org): array
    {
        return ['normalized_email' => LeadNormalizer::email($data['email'] ?? null),
            'normalized_phone' => LeadNormalizer::phone($data['phone'] ?? null, $this->duplicates->country($data, $org))];
    }

    /** Stored as plain text; markup is removed and text that is only markup is refused. */
    public function noteText(string $content, string $field, callable $save): LeadNote
    {
        $text = $this->plain($content);
        if ($text === null) {
            throw ValidationException::withMessages([$field => 'Enter some text for the note.']);
        }

        return $save($text);
    }

    public function plain(?string $value): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : $value;
    }

    private function locked(Lead $lead): Lead
    {
        return Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function identified(array $data): array
    {
        $name = trim((string) ($data['display_name'] ?? '')) ?: trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: trim((string) ($data['company_name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['display_name' => 'Enter a name or a company.']);
        }
        if (empty($data['email']) && empty($data['phone']) && empty($data['whatsapp_number']) && empty($data['alternate_phone'])) {
            throw ValidationException::withMessages(['phone' => 'Enter at least one phone number or email address.']);
        }

        return [...$data, 'display_name' => mb_substr($name, 0, 240)];
    }

    /** Pass the stored values together with the changes, so that editing one end is checked against the other. @param array<string, mixed> $data */
    public function checkRanges(array $data): void
    {
        [$min, $max] = [$data['estimated_budget_min'] ?? null, $data['estimated_budget_max'] ?? null];
        if ($min !== null && $max !== null && (float) $max < (float) $min) {
            throw ValidationException::withMessages(['estimated_budget_max' => 'The maximum budget must not be below the minimum.']);
        }
        [$start, $end] = [$data['expected_start_date'] ?? null, $data['expected_completion_date'] ?? null];
        if ($start && $end && strtotime((string) $end) < strtotime((string) $start)) {
            throw ValidationException::withMessages(['expected_completion_date' => 'The completion date must not be before the start date.']);
        }
    }

    private function activeSource(mixed $id, int $org): void
    {
        LeadSource::query()->where('organization_id', $org)->where('is_active', true)->whereKey($id)->exists()
            || throw ValidationException::withMessages(['lead_source_id' => 'Select an active lead source.']);
    }

    private function initialStatus(?int $id, User $actor, int $org): LeadStatus
    {
        $default = LeadStatus::query()->where('organization_id', $org)->where('is_default', true)->firstOrFail();
        if ($id === null || $id === $default->id) {
            return $default;
        }
        abort_unless($actor->can('leads.change_status'), 403, 'You do not have permission to choose a lead status.');
        $status = LeadStatus::query()->where('organization_id', $org)->where('is_active', true)->find($id);
        if (! $status || $status->lifecycle_category === 'disqualified') {
            throw ValidationException::withMessages(['lead_status_id' => 'Select an active status that does not disqualify the lead.']);
        }

        return $status;
    }

    private function eligibleAssignee(int $id, int $org): User
    {
        $user = User::query()->where('organization_id', $org)->where('status', 'active')->find($id);
        if (! $user || ! $user->can('leads.view')) {
            throw ValidationException::withMessages(['assigned_to' => 'Select an active team member who can work with leads.']);
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<int> ids of the duplicates that were knowingly overridden
     */
    private function guardDuplicates(array $data, User $actor, int $org, ?int $exceptId = null): array
    {
        $found = $this->duplicates->find($data, $org, $exceptId);
        if ($found->isEmpty()) {
            return [];
        }
        $sameExternal = ! empty($data['external_lead_id']) && $found->contains(fn (Lead $lead) => $lead->external_lead_id === $data['external_lead_id']
            && $lead->external_source === ($data['external_source'] ?? null));
        $mayOverride = $actor->can('leads.override_duplicates') && ! $sameExternal;
        if ($mayOverride && ! empty($data['override_duplicate'])) {
            if (trim((string) ($data['duplicate_override_reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['duplicate_override_reason' => 'Give a reason for keeping a separate lead.']);
            }

            return $found->pluck('id')->all();
        }
        throw new HttpResponseException(response()->json([
            'success' => false, 'message' => 'A lead with the same contact details already exists.',
            'data' => [...$this->duplicates->describe($found, $actor, $org), 'can_override' => $mayOverride],
        ], 409));
    }

    /** @param list<int> $ids @param array<string, mixed> $data */
    private function auditOverride(array $ids, array $data, User $actor, Lead $lead): void
    {
        if ($ids) {
            $this->audit->log(AuditAction::LeadDuplicateOverride, $actor, $lead, newValues: ['duplicate_lead_ids' => $ids, 'reason' => $data['duplicate_override_reason']]);
        }
    }

    /** @param array<string, mixed> $data */
    private function syncInterests(Lead $lead, array $data): void
    {
        if (! array_key_exists('interest_ids', $data)) {
            return;
        }
        $ids = array_unique($data['interest_ids'] ?? []);
        $current = $lead->interests()->pluck('lead_interests.id')->all();
        $allowed = LeadInterest::query()->where('organization_id', $lead->organization_id)->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $current))->pluck('id')->all();
        if (count($allowed) !== count($ids)) {
            throw ValidationException::withMessages(['interest_ids' => 'Select active interests from your organization.']);
        }
        $lead->interests()->sync(array_fill_keys($allowed, ['organization_id' => $lead->organization_id]));
    }

    /** @param array<string, mixed> $data */
    private function saveMetadata(Lead $lead, array $data): void
    {
        $values = array_intersect_key($data['attribution'] ?? [], array_flip(self::METADATA));
        if ($values) {
            $lead->sourceMetadata()->updateOrCreate(['lead_id' => $lead->id], [...$values, 'organization_id' => $lead->organization_id]);
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function columns(array $data): array
    {
        return array_diff_key($data, array_flip(['interest_ids', 'initial_note', 'attribution', 'override_duplicate', 'duplicate_override_reason', 'assigned_to', 'lead_status_id']));
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function redact(array $values): array
    {
        foreach (['email', 'phone', 'alternate_phone', 'whatsapp_number', 'address'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = '[changed]';
            }
        }

        return $values;
    }
}
