import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type LeadDashboard } from '@/services/leads.service';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/PageHeader';
import { BarList } from '@/components/leads/BarList';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { getApiErrorMessage } from '@/utils/errors';
import { dateRange, PRESETS, titleCase, type Preset } from '@/utils/leads';

const CARDS: Array<[keyof LeadDashboard['metrics'], string]> = [['total_active', 'Total active leads'], ['new', 'New'], ['assigned', 'Assigned'], ['unassigned', 'Unassigned'], ['contacted', 'Contacted'],
  ['qualified', 'Qualified'], ['on_hold', 'On hold'], ['disqualified', 'Disqualified'], ['qualification_rate', 'Qualification rate']];

export default function LeadDashboardPage() {
  const { timezone } = useAuth();
  const [preset, setPreset] = useState<Preset>('last_30_days');
  const [custom, setCustom] = useState({ from: '', to: '' });
  const range = preset === 'custom' ? Object.fromEntries(Object.entries(custom).filter(([, value]) => value)) : dateRange(preset, timezone);
  const invalid = preset === 'custom' && Boolean(custom.from && custom.to && custom.from > custom.to);
  const summary = useQuery({ queryKey: ['leads-dashboard', range], queryFn: () => leadsService.dashboard(range), placeholderData: keepPreviousData, enabled: !invalid });
  const data = summary.data;

  return (
    <div className="space-y-5">
      <PageHeader title="Lead dashboard" description="Leads created in the chosen period, counted by where they stand now. Archived leads are left out." actions={
        <>
          <div className="w-44"><Select aria-label="Period" value={preset} onChange={(event) => setPreset(event.target.value as Preset)}>
            {Object.entries(PRESETS).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
          </Select></div>
          {preset === 'custom' && (
            <>
              <Input aria-label="From date" className="w-40" type="date" value={custom.from} onChange={(event) => setCustom({ ...custom, from: event.target.value })} />
              <Input aria-label="To date" className="w-40" type="date" value={custom.to} onChange={(event) => setCustom({ ...custom, to: event.target.value })} />
            </>
          )}
        </>
      } />
      {invalid && <p role="alert" className="text-sm font-medium text-danger">The From date must be before the To date.</p>}
      {summary.isError ? <ErrorState message={getApiErrorMessage(summary.error)} onRetry={() => summary.refetch()} /> : (
        <>
          <dl className="stagger grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            {CARDS.map(([key, label]) => (
              <Card key={key} className="p-4 transition-[border-color,box-shadow] hover:border-border-strong hover:shadow-sm">
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="mt-1 text-2xl font-semibold">{data ? <span className="inline-block animate-fade-in">{data.metrics[key]}{key === 'qualification_rate' && '%'}</span> : <Skeleton className="h-8 w-16" />}</dd>
              </Card>
            ))}
          </dl>
          {data && (
            <div className={cn('animate-rise space-y-5 transition-opacity', summary.isPlaceholderData && 'opacity-60 delay-150')}>
              <Card>
                <CardHeader><CardTitle>New leads per day</CardTitle></CardHeader>
                <CardContent><Trend points={data.trend} /></CardContent>
              </Card>
              <div className="grid gap-5 md:grid-cols-2">
                <Card><CardHeader><CardTitle>By status</CardTitle></CardHeader><CardContent><BarList items={data.by_status} /></CardContent></Card>
                <Card><CardHeader><CardTitle>By source</CardTitle></CardHeader><CardContent><BarList items={data.by_source} /></CardContent></Card>
                <Card><CardHeader><CardTitle>By priority</CardTitle></CardHeader><CardContent><BarList items={data.by_priority.map((item) => ({ ...item, name: titleCase(item.name) }))} /></CardContent></Card>
                <Card><CardHeader><CardTitle>By interest level</CardTitle></CardHeader><CardContent><BarList items={data.by_interest.map((item) => ({ ...item, name: titleCase(item.name) }))} /></CardContent></Card>
              </div>
              <Card>
                <CardHeader>
                  <CardTitle>Staff</CardTitle>
                  <CardDescription>Held, qualified, disqualified and not contacted are current figures. New assignments and contacted cover the chosen period.</CardDescription>
                </CardHeader>
                <CardContent className="overflow-x-auto" tabIndex={0} role="region" aria-label="Staff figures">
                  {data.staff_performance.length ? (
                    <table className="w-full text-sm">
                      <thead><tr className="border-b border-border text-left text-muted-foreground">{['Name', 'Held now', 'New assignments', 'Contacted', 'Qualified', 'Disqualified', 'Not contacted'].map((name) => <th key={name} scope="col" className="p-2 font-medium">{name}</th>)}</tr></thead>
                      <tbody>{data.staff_performance.map((person) => (
                        <tr key={person.id} className="border-b border-border transition-colors last:border-0 hover:bg-surface-muted/50">
                          <th scope="row" className="p-2 text-left font-medium">{person.name}</th>
                          {[person.currently_assigned, person.new_assignments, person.contacted, person.qualified, person.disqualified, person.uncontacted].map((value, index) => <td key={index} className="p-2 tabular-nums">{value}</td>)}
                        </tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="text-sm text-muted-foreground">No leads are assigned yet.</p>}
                </CardContent>
              </Card>
              <Card>
                <CardHeader><CardTitle>Recent leads</CardTitle></CardHeader>
                <CardContent>
                  {data.recent_leads.length ? (
                    <ul className="divide-y divide-border text-sm">{data.recent_leads.map((lead) => (
                      <li key={lead.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><Link className="font-medium text-primary underline-offset-2 hover:underline" to={`/leads/${lead.id}`}>{lead.display_name}</Link> <span className="text-muted-foreground">{lead.lead_number}</span></span>
                        <span className="flex items-center gap-2"><Badge>{lead.status?.name}</Badge>{titleCase(lead.priority)}</span>
                      </li>
                    ))}</ul>
                  ) : <p className="text-sm text-muted-foreground">No leads in this period.</p>}
                </CardContent>
              </Card>
            </div>
          )}
        </>
      )}
    </div>
  );
}

function Trend({ points }: { points: LeadDashboard['trend'] }) {
  if (!points.length) return <p className="text-sm text-muted-foreground">No leads in this period.</p>;
  const days = fillDays(points);
  const max = Math.max(...days.map((day) => day.total));
  return (
    <>
      <div aria-hidden="true" className="h-36 border-b border-border">
        <div key={`${days[0].date}/${days.length}`} className="flex h-full origin-bottom animate-grow-y items-end gap-0.5">
        {days.map((day) => (
          <div key={day.date} title={`${day.date}: ${day.total}`} className="group relative flex h-full min-w-0 flex-1 items-end justify-center transition-colors hover:bg-surface-muted">
            <div className="w-full max-w-6 rounded-t bg-primary" style={{ height: `${(day.total / max) * 100}%` }} />
          </div>
        ))}
        </div>
      </div>
      <div aria-hidden="true" className="mt-1 flex justify-between text-xs text-muted-foreground"><span>{days[0].date}</span><span>Busiest day: {max}</span><span>{days[days.length - 1].date}</span></div>
      <details className="mt-3 text-sm">
        <summary className="cursor-pointer text-primary">Show as a table</summary>
        <table className="mt-2"><thead><tr className="text-left text-muted-foreground"><th scope="col" className="pr-6 font-medium">Date</th><th scope="col" className="font-medium">New leads</th></tr></thead>
          <tbody>{points.map((day) => <tr key={day.date}><td className="pr-6">{day.date}</td><td className="tabular-nums">{day.total}</td></tr>)}</tbody></table>
      </details>
    </>
  );
}

/** The server only sends days that had leads. */
function fillDays(points: LeadDashboard['trend']) {
  const totals = new Map(points.map((point) => [point.date, point.total]));
  const days: LeadDashboard['trend'] = [];
  const end = Date.parse(points[points.length - 1].date);
  for (let time = Date.parse(points[0].date); time <= end; time += 86_400_000) {
    const date = new Date(time).toISOString().slice(0, 10);
    days.push({ date, total: totals.get(date) ?? 0 });
  }
  return days;
}
