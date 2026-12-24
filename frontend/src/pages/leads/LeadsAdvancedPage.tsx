import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { Filter, Search, X } from 'lucide-react';
import { leadsService } from '@/services/leads.service';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

export default function LeadsAdvancedPage() {
  const [params, setParams] = useSearchParams();
  const [selected, setSelected] = useState<number[]>([]);
  const client = useQueryClient();
  const filters = useMemo(() => ({
    search: params.get('search') ?? '', priority: params.get('priority') ?? '',
    lead_status_id: params.get('status') ? Number(params.get('status')) : undefined,
    lead_source_id: params.get('source') ? Number(params.get('source')) : undefined,
    archived: params.get('archived') === '1', per_page: 20,
  }), [params]);
  const list = useQuery({ queryKey: ['leads', filters], queryFn: () => leadsService.list(filters) });
  const sources = useQuery({ queryKey: ['lead-sources'], queryFn: leadsService.sources });
  const statuses = useQuery({ queryKey: ['lead-statuses'], queryFn: leadsService.statuses });
  const bulk = useMutation({ mutationFn: (operation: 'archive' | 'priority') => leadsService.bulk(operation, { lead_ids: selected, ...(operation === 'priority' ? { priority: 'high' } : {}) }), onSuccess: () => { setSelected([]); client.invalidateQueries({ queryKey: ['leads'] }); } });
  const setFilter = (key: string, value: string) => { const next = new URLSearchParams(params); if (value) next.set(key, value); else next.delete(key); setParams(next); };
  useEffect(() => {
    // Keep selections limited to the currently visible result set after a filter changes.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setSelected(current => current.filter(id => list.data?.data.some(lead => lead.id === id)));
  }, [list.data]);
  const allSelected = Boolean(list.data?.data.length) && list.data?.data.every(lead => selected.includes(lead.id));
  return <div className="space-y-5"><PageHeader title="Leads" description="Search, filter, and manage business enquiries." /><Card><CardContent className="space-y-3 p-4"><div className="flex flex-wrap gap-3"><div className="relative min-w-[240px] flex-1"><Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" /><Input className="pl-9" placeholder="Search name, email, phone, company..." value={filters.search} onChange={e => setFilter('search', e.target.value)} /></div><select aria-label="Filter by priority" className="h-10 rounded-md border border-border bg-background px-3 text-sm" value={filters.priority} onChange={e => setFilter('priority', e.target.value)}><option value="">All priorities</option>{['low', 'medium', 'high', 'urgent'].map(value => <option key={value} value={value}>{value}</option>)}</select><select aria-label="Filter by status" className="h-10 rounded-md border border-border bg-background px-3 text-sm" value={params.get('status') ?? ''} onChange={e => setFilter('status', e.target.value)}><option value="">All statuses</option>{statuses.data?.map(status => <option key={status.id} value={status.id}>{status.name}</option>)}</select><select aria-label="Filter by source" className="h-10 rounded-md border border-border bg-background px-3 text-sm" value={params.get('source') ?? ''} onChange={e => setFilter('source', e.target.value)}><option value="">All sources</option>{sources.data?.map(source => <option key={source.id} value={source.id}>{source.name}</option>)}</select><Button variant={filters.archived ? 'default' : 'outline'} onClick={() => setFilter('archived', filters.archived ? '' : '1')}><Filter className="mr-2 h-4 w-4" />{filters.archived ? 'Archived' : 'Active'}</Button>{(filters.search || filters.priority || params.get('status') || params.get('source') || filters.archived) && <Button variant="ghost" onClick={() => setParams({})}><X className="mr-2 h-4 w-4" />Clear</Button>}</div>{selected.length > 0 && <div className="flex items-center gap-2 rounded-md bg-muted p-2 text-sm"><span>{selected.length} selected</span><Button size="sm" variant="outline" onClick={() => bulk.mutate('priority')} disabled={bulk.isPending}>Mark high priority</Button><Button size="sm" variant="outline" onClick={() => bulk.mutate('archive')} disabled={bulk.isPending}>Archive</Button></div>}</CardContent></Card>{list.isError ? <ErrorState onRetry={() => list.refetch()} /> : <Card><CardContent className="p-0"><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="border-b text-left"><th className="p-4"><input aria-label="Select all leads" type="checkbox" checked={allSelected} onChange={e => setSelected(e.target.checked ? (list.data?.data.map(lead => lead.id) ?? []) : [])} /></th><th className="p-4">Lead</th><th className="p-4">Company</th><th className="p-4">Source</th><th className="p-4">Status</th><th className="p-4">Priority</th><th className="p-4">Assigned</th></tr></thead><tbody>{list.data?.data.map(lead => <tr key={lead.id} className="border-b last:border-0"><td className="p-4"><input aria-label={`Select ${lead.display_name}`} type="checkbox" checked={selected.includes(lead.id)} onChange={e => setSelected(current => e.target.checked ? [...current, lead.id] : current.filter(id => id !== lead.id))} /></td><td className="p-4"><Link className="font-medium text-primary hover:underline" to={`/leads/${lead.id}`}>{lead.display_name}</Link><div className="text-xs text-muted-foreground">{lead.lead_number}<br />{lead.email || lead.phone || 'No contact yet'}</div></td><td className="p-4">{lead.company_name || '—'}</td><td className="p-4">{lead.source?.name || '—'}</td><td className="p-4"><Badge>{lead.status?.name || '—'}</Badge></td><td className="p-4 capitalize">{lead.priority}</td><td className="p-4">{lead.assignee?.name || 'Unassigned'}</td></tr>)}{!list.data?.data.length && <tr><td colSpan={7} className="p-10 text-center text-muted-foreground">No leads found.</td></tr>}</tbody></table></div></CardContent></Card>}</div>;
}
