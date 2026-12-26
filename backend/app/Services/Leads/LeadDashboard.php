<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadContactOutcome;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Definitions, all limited to leads the person may see and excluding archived leads:
 *  - Headline and breakdown figures: leads CREATED in the period, counted by their CURRENT state.
 *  - contacted: such leads with at least one recorded contact attempt.
 *  - qualification_rate: qualified / all leads created in the period (0 when there are none). Not a sales conversion rate.
 *  - Staff "currently_assigned", "qualified", "disqualified" and "uncontacted" describe the leads a person holds NOW, whatever the period.
 *  - Staff "new_assignments" and "contacted" are distinct leads assigned to, or contacted by, that person IN the period.
 */
class LeadDashboard
{
    public function __construct(private readonly LeadAccess $access, private readonly LeadFilters $filters) {}

    /** @return array<string, mixed> */
    public function summary(User $actor, int $org, ?string $from, ?string $to): array
    {
        $visible = fn (): Builder => $this->access->visible(Lead::query()->whereNull('leads.archived_at'), $actor, $org);
        $period = function () use ($visible, $from, $to, $org): Builder {
            $query = $visible();
            $this->filters->between($query, 'leads.created_at', $from, $to, $org);

            return $query;
        };
        $row = $period()->join('lead_statuses as s', 's.id', '=', 'leads.lead_status_id')->toBase()->selectRaw("COUNT(*) total_active,
            SUM(s.lifecycle_category='new') as `new`, SUM(leads.assigned_to IS NOT NULL) assigned, SUM(leads.assigned_to IS NULL) unassigned,
            SUM(leads.last_contacted_at IS NOT NULL) contacted, SUM(s.lifecycle_category='qualified') qualified,
            SUM(s.lifecycle_category='on_hold') on_hold, SUM(s.lifecycle_category='disqualified') disqualified")->first();
        $metrics = array_map('intval', (array) $row);
        $metrics['qualification_rate'] = $metrics['total_active'] ? round($metrics['qualified'] / $metrics['total_active'] * 100, 1) : 0;

        $named = fn (string $table, string $column) => $period()->join("{$table} as x", 'x.id', '=', "leads.{$column}")->toBase()
            ->groupBy('x.id', 'x.name', 'x.color')->orderByDesc('total')->orderBy('x.name')->get(['x.id', 'x.name', 'x.color', DB::raw('COUNT(*) total')]);
        $plain = fn (string $column) => $period()->toBase()->groupBy($column)->orderByDesc('total')->get(["{$column} as name", DB::raw('COUNT(*) total')]);

        return [
            'period' => ['from' => $from, 'to' => $to, 'timezone' => $this->access->timezone($org)],
            'metrics' => $metrics,
            'by_status' => $named('lead_statuses', 'lead_status_id'),
            'by_source' => $named('lead_sources', 'lead_source_id'),
            'by_priority' => $plain('priority'),
            'by_interest' => $plain('interest_level'),
            'trend' => $this->trend($period(), $org),
            'recent_leads' => $period()->with(['source:id,name', 'status:id,name,color', 'assignee:id,name'])->orderByDesc('leads.created_at')->orderByDesc('leads.id')->limit(10)->get(),
            'staff_performance' => $this->staff($visible, $org, $from, $to),
        ];
    }

    /** @return list<array{date: string, total: int}> */
    private function trend(Builder $query, int $org): array
    {
        $timezone = $this->access->timezone($org);
        $days = [];
        foreach ($query->toBase()->selectRaw('LEFT(leads.created_at, 16) minute, COUNT(*) total')->groupBy('minute')->cursor() as $row) {
            $day = CarbonImmutable::parse($row->minute, 'UTC')->setTimezone($timezone)->toDateString();
            $days[$day] = ($days[$day] ?? 0) + (int) $row->total;
        }
        ksort($days);

        return array_map(fn (string $date, int $total) => compact('date', 'total'), array_keys($days), $days);
    }

    /** @return list<array<string, mixed>> */
    private function staff(callable $visible, int $org, ?string $from, ?string $to): array
    {
        $held = $visible()->whereNotNull('leads.assigned_to')->join('lead_statuses as s', 's.id', '=', 'leads.lead_status_id')->toBase()
            ->groupBy('leads.assigned_to')->selectRaw("leads.assigned_to user_id, COUNT(*) currently_assigned, SUM(s.lifecycle_category='qualified') qualified,
                SUM(s.lifecycle_category='disqualified') disqualified, SUM(leads.last_contacted_at IS NULL) uncontacted")->get()->keyBy('user_id');

        $count = function (Builder $query, string $date, string $user) use ($visible, $org, $from, $to) {
            $this->filters->between($query, $date, $from, $to, $org);

            return $query->whereNotNull($user)->whereIn('lead_id', $visible()->select('leads.id'))->toBase()
                ->groupBy($user)->selectRaw("{$user} user_id, COUNT(DISTINCT lead_id) total")->pluck('total', 'user_id');
        };
        $assigned = $count(LeadAssignment::query(), 'assigned_at', 'assigned_user_id');
        $contacted = $count(LeadContactOutcome::query(), 'contacted_at', 'user_id');

        $ids = $held->keys()->merge($assigned->keys())->merge($contacted->keys())->unique();

        return User::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name,
            'currently_assigned' => (int) ($held[$user->id]->currently_assigned ?? 0), 'new_assignments' => (int) ($assigned[$user->id] ?? 0),
            'contacted' => (int) ($contacted[$user->id] ?? 0), 'qualified' => (int) ($held[$user->id]->qualified ?? 0),
            'disqualified' => (int) ($held[$user->id]->disqualified ?? 0), 'uncontacted' => (int) ($held[$user->id]->uncontacted ?? 0),
        ])->all();
    }
}
