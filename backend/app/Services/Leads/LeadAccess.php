<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The single definition of which leads a person may see or be given. */
class LeadAccess
{
    /** @var array<int, string> */
    private array $timezones = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public function organizationId(User $actor): int
    {
        $id = $this->context->id() ?? $actor->organization_id;
        abort_unless($id, 422, 'Select an organization before managing leads.');

        return (int) $id;
    }

    /** @param Builder<Lead> $query */
    public function visible(Builder $query, User $actor, int $organizationId): Builder
    {
        $query->where('leads.organization_id', $organizationId);
        if (! $actor->can('leads.view_all')) {
            $query->where(fn (Builder $q) => $q->where('leads.assigned_to', $actor->id)->orWhere('leads.created_by', $actor->id));
        }

        return $query;
    }

    public function canSee(User $actor, Lead $lead, int $organizationId): bool
    {
        return (int) $lead->organization_id === $organizationId && $actor->can('leads.view')
            && ($actor->can('leads.view_all') || (int) $lead->assigned_to === $actor->id || (int) $lead->created_by === $actor->id);
    }

    public function authorize(User $actor, Lead $lead, ?string $permission = null): void
    {
        $organizationId = $this->organizationId($actor);
        abort_unless((int) $lead->organization_id === $organizationId, 404);
        abort_unless($this->canSee($actor, $lead, $organizationId), 403, 'You do not have access to this lead.');
        abort_if($permission !== null && ! $actor->can($permission), 403, 'You do not have permission to perform this action.');
        abort_if($permission !== null && $permission !== 'leads.archive' && $lead->archived_at !== null, 409, 'Restore this lead before changing it.');
    }

    /** Active people in the organization whose role lets them work with leads. */
    public function assignableUsers(int $organizationId): Collection
    {
        return User::query()->where('organization_id', $organizationId)->where('status', 'active')
            ->permission('leads.view')->orderBy('name')->get(['id', 'name']);
    }

    public function timezone(int $organizationId): string
    {
        return $this->timezones[$organizationId] ??= Setting::query()
            ->where(['organization_id' => $organizationId, 'group' => 'regional', 'key' => 'timezone'])->value('value')
            ?: (Organization::query()->whereKey($organizationId)->value('timezone') ?: config('crm.defaults.timezone'));
    }
}
