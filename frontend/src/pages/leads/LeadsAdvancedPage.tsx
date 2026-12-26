import { useMemo, useState } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { Columns3, Filter, Plus, X } from 'lucide-react';
import { toast } from 'sonner';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type LeadFilters, type LeadQuery } from '@/services/leads.service';
import type { Lead } from '@/types';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { BulkActions } from '@/components/leads/BulkActions';
import { DebouncedInput } from '@/components/leads/DebouncedInput';
import { QuickAddLeadDialog } from '@/components/leads/QuickAddLeadDialog';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { getApiErrorMessage } from '@/utils/errors';
import { formatDateTime } from '@/utils/format';
import { INTEREST_LEVELS, PRIORITIES, saveBlob, titleCase } from '@/utils/leads';

type View = 'all' | 'mine' | 'unassigned' | 'archived';
const VIEWS: Record<View, { title: string; description: string; filters: LeadFilters }> = {
  all: { title: 'Leads', description: 'Search, filter and manage business enquiries.', filters: {} },
  mine: { title: 'My leads', description: 'Leads assigned to you.', filters: { mine: 1 } },
  unassigned: { title: 'Unassigned leads', description: 'Leads waiting for an owner.', filters: { unassigned: 1 } },
  archived: { title: 'Archived leads', description: 'Archived leads are hidden everywhere else. Open one to restore it.', filters: { archived: 1 } },
};
const MORE_FILTERS = ['interest_level', 'interest_id', 'country_code', 'state', 'city', 'created_from', 'created_to', 'contacted_from', 'contacted_to', 'budget_min', 'budget_max', 'budget_currency'] as const;
const FILTER_KEYS = ['search', 'priority', 'lead_status_id', 'lead_source_id', 'assigned_to', ...MORE_FILTERS] as const;
type FilterKey = (typeof FILTER_KEYS)[number];
const SORTS = { 'created_at.desc': 'Newest first', 'created_at.asc': 'Oldest first', 'display_name.asc': 'Name A to Z', 'display_name.desc': 'Name Z to A', 'priority.desc': 'Highest priority', 'last_contacted_at.desc': 'Recently contacted', 'last_contacted_at.asc': 'Longest since contact' };
const PAGE_SIZES = [20, 50, 100];
const COLUMNS = { company: 'Company', source: 'Source', status: 'Status', interests: 'Interests', priority: 'Priority', assignee: 'Assigned to', city: 'City', contacted: 'Last contacted', created: 'Created' } as const;
type Column = keyof typeof COLUMNS;
const DEFAULT_COLUMNS: Column[] = ['company', 'source', 'status', 'priority', 'assignee', 'created'];
const COLUMN_KEY = 'crm.leads.columns';

function savedColumns(): Column[] {
  try {
    const saved: unknown = JSON.parse(localStorage.getItem(COLUMN_KEY) ?? 'null');
    return Array.isArray(saved) ? saved.filter((key): key is Column => key in COLUMNS) : DEFAULT_COLUMNS;
  } catch {
    return DEFAULT_COLUMNS;
  }
}

export default function LeadsAdvancedPage({ view = 'all' }: { view?: View }) {
  const { hasPermission, timezone, paginationSize } = useAuth();
  const [params, setParams] = useSearchParams();
  const [columns, setColumns] = useState<Column[]>(savedColumns);
  const [showColumns, setShowColumns] = useState(false);
  const [showMore, setShowMore] = useState(() => MORE_FILTERS.some((key) => params.has(key)));
  const [quickAdd, setQuickAdd] = useState(false);
  const [selection, setSelection] = useState<{ scope: string; ids: number[]; allMatching: boolean }>({ scope: '', ids: [], allMatching: false });

  const filters = useMemo<LeadFilters>(() => ({
    ...Object.fromEntries(FILTER_KEYS.filter((key) => params.get(key)).map((key) => [key, params.get(key)])),
    ...VIEWS[view].filters,
  }), [params, view]);
  const sort = (params.get('sort') ?? '') in SORTS ? params.get('sort')! : 'created_at.desc';
  const perPage = Number(params.get('per_page')) || (paginationSize <= 100 ? paginationSize : 20);
  const query: LeadQuery = { ...filters, sort: sort.split('.')[0], direction: sort.split('.')[1], page: Number(params.get('page')) || 1, per_page: perPage };

  const list = useQuery({ queryKey: ['leads', query], queryFn: () => leadsService.list(query), placeholderData: keepPreviousData });
  const sources = useQuery({ queryKey: ['lead-config', 'sources'], queryFn: leadsService.sources });
  const statuses = useQuery({ queryKey: ['lead-config', 'statuses'], queryFn: leadsService.statuses });
  const interests = useQuery({ queryKey: ['lead-config', 'interests'], queryFn: leadsService.interests, enabled: showMore });
  const canPickPeople = hasPermission('leads.assign');
  const people = useQuery({ queryKey: ['lead-assignees'], queryFn: leadsService.assignableUsers, enabled: canPickPeople });

  // A selection belongs to the filters it was made under, so changing them drops it.
  const scope = JSON.stringify(filters);
  const selected = selection.scope === scope ? selection.ids : [];
  const allMatching = selection.scope === scope && selection.allMatching;
  const select = (ids: number[], all = false) => setSelection({ scope, ids, allMatching: all });

  const setParam = (key: string, value: string) => setParams((current) => {
    const next = new URLSearchParams(current);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key !== 'page') next.delete('page');
    return next;
  }, { replace: key !== 'page' });
  const exporting = useMutation({
    mutationFn: async (format: 'csv' | 'xlsx') => saveBlob(await leadsService.export({ ...filters, sort: query.sort, direction: query.direction, ...(selected.length && !allMatching ? { ids: selected } : {}) }, format), `leads.${format}`),
    onSuccess: () => toast.success('Export downloaded.'),
    onError: async (error) => toast.error(await blobErrorMessage(error)),
  });

  const rows = list.data?.data ?? [];
  const total = list.data?.meta.total ?? 0;
  const pageSelected = rows.length > 0 && rows.every((lead) => allMatching || selected.includes(lead.id));
  const activeFilters = FILTER_KEYS.filter((key) => params.get(key));
  const moreCount = MORE_FILTERS.filter((key) => params.get(key)).length;
  const canBulk = view !== 'archived' && hasPermission('leads.bulk');
  const canSelect = canBulk || hasPermission('leads.export');
  const text = (key: FilterKey, label: string, props: Partial<React.ComponentProps<typeof DebouncedInput>> = {}, upper = false) => (
    <FormField label={label}><DebouncedInput {...props} value={params.get(key) ?? ''} onCommit={(value) => setParam(key, upper ? value.toUpperCase() : value)} /></FormField>
  );
  const date = (key: FilterKey, label: string) => <FormField label={label}><Input type="date" value={params.get(key) ?? ''} onChange={(event) => setParam(key, event.target.value)} /></FormField>;
  const choice = (key: FilterKey, label: string, all: string, options: Array<[string | number, string]>) => (
    <div className="w-full sm:w-44">
      <Select aria-label={label} value={params.get(key) ?? ''} onChange={(event) => setParam(key, event.target.value)}>
        <option value="">{all}</option>
        {options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}
      </Select>
    </div>
  );
  const names = (items?: Array<{ id: number; name: string }>): Array<[number, string]> => items?.map((item) => [item.id, item.name]) ?? [];
  const cell: Record<Column, (lead: Lead) => React.ReactNode> = {
    company: (lead) => lead.company_name || '—',
    source: (lead) => lead.source?.name || '—',
    status: (lead) => <Badge variant={lead.status?.lifecycle_category === 'disqualified' ? 'neutral' : 'default'}>{lead.status?.name ?? '—'}</Badge>,
    interests: (lead) => lead.interests?.map((item) => item.name).join(', ') || '—',
    priority: (lead) => titleCase(lead.priority),
    assignee: (lead) => lead.assignee?.name || 'Unassigned',
    city: (lead) => lead.city || '—',
    contacted: (lead) => (lead.last_contacted_at ? formatDateTime(lead.last_contacted_at, timezone) : 'Not yet'),
    created: (lead) => formatDateTime(lead.created_at, timezone),
  };
  const shown = (Object.keys(COLUMNS) as Column[]).filter((key) => columns.includes(key));

  return (
    <div className="space-y-5">
      <PageHeader
        title={VIEWS[view].title}
        description={VIEWS[view].description}
        actions={
          <>
            {hasPermission('leads.export') && (
              <>
                <Button variant="outline" size="sm" disabled={exporting.isPending || !total} onClick={() => exporting.mutate('csv')}>Export CSV</Button>
                <Button variant="outline" size="sm" disabled={exporting.isPending || !total} onClick={() => exporting.mutate('xlsx')}>Export XLSX</Button>
              </>
            )}
            {view !== 'archived' && hasPermission('leads.create') && (
              <>
                <Button variant="outline" size="sm" onClick={() => setQuickAdd(true)}>Quick add</Button>
                <Button size="sm" asChild><Link to="/leads/new"><Plus className="h-4 w-4" />Create lead</Link></Button>
              </>
            )}
          </>
        }
      />
      {view === 'all' && <Summary />}
      <Card>
        <CardContent className="space-y-3 p-4">
          <div className="flex flex-wrap gap-2">
            <div className="w-full lg:w-72">
              <DebouncedInput type="search" aria-label="Search leads" placeholder="Search name, email, phone, company..." value={params.get('search') ?? ''} onCommit={(value) => setParam('search', value)} />
            </div>
            {choice('lead_status_id', 'Filter by status', 'All statuses', names(statuses.data))}
            {choice('lead_source_id', 'Filter by source', 'All sources', names(sources.data))}
            {choice('priority', 'Filter by priority', 'All priorities', PRIORITIES.map((value) => [value, titleCase(value)]))}
            {view === 'all' && canPickPeople && choice('assigned_to', 'Filter by assignee', 'All assignees', names(people.data))}
            <div className="w-full sm:w-52">
              <Select aria-label="Sort leads" value={sort} onChange={(event) => setParam('sort', event.target.value)}>
                {Object.entries(SORTS).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
              </Select>
            </div>
            <Button variant="outline" aria-expanded={showMore} aria-controls="more-lead-filters" onClick={() => setShowMore(!showMore)}><Filter className="h-4 w-4" />More filters{moreCount > 0 && ` (${moreCount})`}</Button>
            <Button variant="outline" aria-expanded={showColumns} aria-controls="lead-columns" onClick={() => setShowColumns(!showColumns)}><Columns3 className="h-4 w-4" />Columns</Button>
            {activeFilters.length > 0 && <Button variant="ghost" onClick={() => setParams({}, { replace: true })}><X className="h-4 w-4" />Clear filters</Button>}
          </div>
          {showMore && (
            <div id="more-lead-filters" className="animate-panel-in grid gap-3 border-t border-border pt-3 sm:grid-cols-2 lg:grid-cols-4">
              <FormField label="Interest level">
                <Select value={params.get('interest_level') ?? ''} onChange={(event) => setParam('interest_level', event.target.value)}>
                  <option value="">Any</option>
                  {INTEREST_LEVELS.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}
                </Select>
              </FormField>
              <FormField label="Service interest">
                <Select value={params.get('interest_id') ?? ''} onChange={(event) => setParam('interest_id', event.target.value)}>
                  <option value="">Any</option>
                  {names(interests.data).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
                </Select>
              </FormField>
              {text('city', 'City')}
              {text('state', 'State')}
              {text('country_code', 'Country code', { maxLength: 2, placeholder: 'IN' }, true)}
              {text('budget_min', 'Budget from', { type: 'number', min: 0 })}
              {text('budget_max', 'Budget to', { type: 'number', min: 0 })}
              {text('budget_currency', 'Budget currency', { maxLength: 3, placeholder: 'INR' }, true)}
              {date('created_from', 'Created from')}
              {date('created_to', 'Created to')}
              {date('contacted_from', 'Last contacted from')}
              {date('contacted_to', 'Last contacted to')}
            </div>
          )}
          {showColumns && (
            <fieldset id="lead-columns" className="animate-panel-in border-t border-border pt-3">
              <legend className="sr-only">Columns to show</legend>
              <div className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                {(Object.keys(COLUMNS) as Column[]).map((key) => (
                  <label key={key} className="flex items-center gap-2">
                    <input type="checkbox" checked={columns.includes(key)} onChange={(event) => {
                      const next = event.target.checked ? [...columns, key] : columns.filter((item) => item !== key);
                      setColumns(next);
                      localStorage.setItem(COLUMN_KEY, JSON.stringify(next));
                    }} />
                    {COLUMNS[key]}
                  </label>
                ))}
              </div>
            </fieldset>
          )}
          {(selected.length > 0 || allMatching) && (canBulk ? (
            <BulkActions selected={selected} allMatching={allMatching} total={total} filters={filters} statuses={statuses.data ?? []} people={people.data ?? []}
              onSelectAllMatching={() => select(selected, true)} onDone={() => select([])} />
          ) : (
            <div className="flex items-center gap-2 text-sm"><span>{selected.length} selected for export</span><Button size="sm" variant="ghost" onClick={() => select([])}>Clear selection</Button></div>
          ))}
        </CardContent>
      </Card>
      {list.isError ? <ErrorState message={getApiErrorMessage(list.error)} onRetry={() => list.refetch()} /> : (
        <Card>
          <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Lead list" aria-busy={list.isFetching}>
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-border text-left text-muted-foreground">
                  {canSelect && <th scope="col" className="w-10 p-3"><input type="checkbox" aria-label="Select all leads on this page" checked={pageSelected} disabled={!rows.length}
                    onChange={(event) => select(event.target.checked ? [...new Set([...selected, ...rows.map((lead) => lead.id)])] : selected.filter((id) => !rows.some((lead) => lead.id === id)))} /></th>}
                  <th scope="col" className="p-3 font-medium">Lead</th>
                  {shown.map((key) => <th key={key} scope="col" className="whitespace-nowrap p-3 font-medium">{COLUMNS[key]}</th>)}
                </tr>
              </thead>
              <tbody className={cn('transition-opacity', list.isPlaceholderData && 'opacity-60 delay-150')}>
                {list.isPending && Array.from({ length: 5 }, (_, index) => <tr key={index}><td colSpan={shown.length + 2} className="p-3"><Skeleton className="h-8 w-full" /></td></tr>)}
                {rows.map((lead) => (
                  <tr key={lead.id} className="animate-fade-in border-b border-border transition-colors last:border-0 hover:bg-surface-muted/50">
                    {canSelect && <td className="p-3"><input type="checkbox" aria-label={`Select ${lead.display_name}`} checked={allMatching || selected.includes(lead.id)}
                      onChange={(event) => {
                        const base = allMatching ? rows.map((row) => row.id) : selected;
                        select(event.target.checked ? [...base, lead.id] : base.filter((id) => id !== lead.id));
                      }} /></td>}
                    <td className="min-w-44 p-3">
                      <Link className="font-medium text-primary underline-offset-2 hover:underline" to={`/leads/${lead.id}`}>{lead.display_name}</Link>
                      <div className="text-xs text-muted-foreground">{lead.lead_number}<br />{lead.email || lead.phone || 'No contact yet'}</div>
                    </td>
                    {shown.map((key) => <td key={key} className="whitespace-nowrap p-3">{cell[key](lead)}</td>)}
                  </tr>
                ))}
                {!list.isPending && !rows.length && (
                  <tr><td colSpan={shown.length + 2} className="p-10 text-center text-muted-foreground">{activeFilters.length ? 'No leads match these filters.' : 'No leads here yet.'}</td></tr>
                )}
              </tbody>
            </table>
          </div>
          {list.data && total > 0 && (
            <>
              <Pagination meta={list.data.meta} onPageChange={(page) => setParam('page', String(page))} />
              <div className="flex items-center justify-end gap-2 px-4 pb-3 text-xs text-muted-foreground">
                <span>Leads per page</span>
                <div className="w-20"><Select aria-label="Leads per page" value={String(perPage)} onChange={(event) => setParam('per_page', event.target.value)}>
                  {[...new Set([...PAGE_SIZES, perPage])].sort((a, b) => a - b).map((size) => <option key={size} value={size}>{size}</option>)}
                </Select></div>
              </div>
            </>
          )}
        </Card>
      )}
      <DialogPresence>{quickAdd && <QuickAddLeadDialog onClose={() => setQuickAdd(false)} />}</DialogPresence>
    </div>
  );
}

function Summary() {
  const summary = useQuery({ queryKey: ['leads-dashboard', {}], queryFn: () => leadsService.dashboard() });
  const metrics = summary.data?.metrics;
  if (summary.isError) return null;
  return (
    <dl aria-label="All active leads" className="grid grid-cols-3 gap-3 rounded-lg border border-border bg-surface p-4 lg:grid-cols-6">
      {([['Active', 'total_active'], ['New', 'new'], ['Assigned', 'assigned'], ['Unassigned', 'unassigned'], ['Qualified', 'qualified'], ['Disqualified', 'disqualified']] as const).map(([label, key]) => (
        <div key={key}><dt className="text-xs text-muted-foreground">{label}</dt><dd className="text-xl font-semibold">{metrics?.[key] ?? '–'}</dd></div>
      ))}
    </dl>
  );
}

/** Downloads ask for a blob, so an error message arrives as a blob too. */
async function blobErrorMessage(error: unknown): Promise<string> {
  const body = (error as { response?: { data?: unknown } }).response?.data;
  if (body instanceof Blob) {
    try {
      return (JSON.parse(await body.text()) as { message?: string }).message ?? getApiErrorMessage(error);
    } catch {
      return getApiErrorMessage(error);
    }
  }
  return getApiErrorMessage(error);
}
