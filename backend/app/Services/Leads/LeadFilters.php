<?php

namespace App\Services\Leads;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Shared by the list, exports and "select all matching" so their scope can never differ. */
class LeadFilters
{
    public const RULES = [
        'search' => 'nullable|string|max:200', 'archived' => 'nullable|in:0,1,true,false',
        'lead_source_id' => 'nullable|integer', 'lead_status_id' => 'nullable|integer', 'assigned_to' => 'nullable|integer',
        'unassigned' => 'nullable|in:0,1,true,false', 'mine' => 'nullable|in:0,1,true,false',
        'priority' => 'nullable|in:low,medium,high,urgent', 'interest_level' => 'nullable|in:cold,warm,hot,unknown',
        'interest_id' => 'nullable|integer', 'country_code' => 'nullable|string|max:3', 'state' => 'nullable|string|max:120',
        'city' => 'nullable|string|max:120', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
        'created_from' => 'nullable|date_format:Y-m-d', 'created_to' => 'nullable|date_format:Y-m-d',
        'contacted_from' => 'nullable|date_format:Y-m-d', 'contacted_to' => 'nullable|date_format:Y-m-d',
        'budget_min' => 'nullable|numeric|min:0', 'budget_max' => 'nullable|numeric|min:0', 'budget_currency' => 'nullable|string|size:3',
        'sort' => 'nullable|string|max:40', 'direction' => 'nullable|in:asc,desc',
    ];

    public function __construct(private readonly LeadAccess $access) {}

    /** @return array<string, mixed> */
    public function validated(Request $request): array
    {
        return array_filter($request->validate(self::RULES), fn ($value) => $value !== null && $value !== '');
    }

    /** @param array<string, mixed> $f */
    public function apply(Builder $query, array $f, int $organizationId, int $actorId): Builder
    {
        $on = fn (string $key): bool => filter_var($f[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        $on('archived') ? $query->whereNotNull('leads.archived_at') : $query->whereNull('leads.archived_at');

        if (($search = trim((string) ($f['search'] ?? ''))) !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $digits = preg_match('/^[\d\s()+.\-]+$/', $search) ? ltrim(preg_replace('/\D+/', '', $search), '0') : '';
            $query->where(function (Builder $q) use ($like, $digits): void {
                foreach (['lead_number', 'display_name', 'company_name', 'email', 'phone', 'city', 'external_lead_id'] as $column) {
                    $q->orWhere('leads.'.$column, 'like', $like);
                }
                if (strlen($digits) >= 5) {
                    $q->orWhere('leads.normalized_phone', 'like', '%'.$digits.'%');
                }
            });
        }
        foreach (['lead_source_id', 'lead_status_id', 'priority', 'interest_level', 'assigned_to', 'country_code', 'state', 'city', 'budget_currency'] as $field) {
            if (isset($f[$field])) {
                $query->where('leads.'.$field, $f[$field]);
            }
        }
        if (isset($f['interest_id'])) {
            $query->whereHas('interests', fn (Builder $q) => $q->whereKey($f['interest_id']));
        }
        if ($on('unassigned')) {
            $query->whereNull('leads.assigned_to');
        }
        if ($on('mine')) {
            $query->where('leads.assigned_to', $actorId);
        }
        $this->between($query, 'leads.created_at', $f['created_from'] ?? $f['from'] ?? null, $f['created_to'] ?? $f['to'] ?? null, $organizationId);
        $this->between($query, 'leads.last_contacted_at', $f['contacted_from'] ?? null, $f['contacted_to'] ?? null, $organizationId);

        if (isset($f['budget_min']) || isset($f['budget_max'])) {
            // Amounts in different currencies are not comparable, so a budget range always applies to one currency.
            if (! isset($f['budget_currency'])) {
                $query->where('leads.budget_currency', Organization::query()->whereKey($organizationId)->value('currency') ?: config('crm.defaults.currency'));
            }
            if (isset($f['budget_min'])) {
                $query->whereRaw('COALESCE(leads.estimated_budget_max, leads.estimated_budget_min) >= ?', [$f['budget_min']]);
            }
            if (isset($f['budget_max'])) {
                $query->whereRaw('COALESCE(leads.estimated_budget_min, leads.estimated_budget_max) <= ?', [$f['budget_max']]);
            }
        }

        return $query;
    }

    /** @param array<string, mixed> $f */
    public function sort(Builder $query, array $f): Builder
    {
        $direction = ($f['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $sort = in_array($f['sort'] ?? '', ['created_at', 'display_name', 'priority', 'lead_number', 'last_contacted_at'], true) ? $f['sort'] : 'created_at';
        $sort === 'priority'
            ? $query->orderByRaw("FIELD(leads.priority, 'low', 'medium', 'high', 'urgent') ".$direction)
            : $query->orderBy('leads.'.$sort, $direction);

        return $query->orderBy('leads.id', $direction);
    }

    /** Dates are whole days in the organization's timezone; timestamps are stored in UTC. */
    public function between(Builder $query, string $column, ?string $from, ?string $to, int $organizationId): void
    {
        $timezone = $this->access->timezone($organizationId);
        if ($from) {
            $query->where($column, '>=', CarbonImmutable::parse($from, $timezone)->startOfDay()->utc());
        }
        if ($to) {
            $query->where($column, '<', CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay()->utc());
        }
    }
}
