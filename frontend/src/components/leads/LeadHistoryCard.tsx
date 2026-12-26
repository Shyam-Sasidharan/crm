import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useAuth } from '@/hooks/useAuth';
import { leadsService } from '@/services/leads.service';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatAuditAction, formatDateTime } from '@/utils/format';
import { CONTACT_OUTCOMES } from '@/utils/leads';

const TABS = { status: 'Status', assignment: 'Assignment', contact: 'Contact', audit: 'All activity' } as const;
type Tab = keyof typeof TABS;
interface Entry { id: number; at: string; text: string; detail?: string | null; by?: string }

export function LeadHistoryCard({ leadId }: { leadId: number }) {
  const { timezone } = useAuth();
  const [tab, setTab] = useState<Tab>('status');
  const history = useQuery({ queryKey: ['lead-history', leadId], queryFn: () => leadsService.history(leadId) });
  const data = history.data;
  const entries: Record<Tab, Entry[]> = {
    status: data?.status_history.map((item) => ({ id: item.id, at: item.created_at, text: item.previous_status ? `${item.previous_status.name} to ${item.new_status?.name ?? 'unknown'}` : `Started as ${item.new_status?.name ?? 'unknown'}`, detail: item.change_reason, by: item.changer?.name })) ?? [],
    assignment: data?.assignments.map((item) => ({ id: item.id, at: item.assigned_at, text: `${item.previous_user?.name ?? 'Unassigned'} to ${item.assigned_user?.name ?? 'Unassigned'}`, detail: item.assignment_reason, by: item.assigner?.name })) ?? [],
    contact: data?.contact_outcomes.map((item) => ({ id: item.id, at: item.contacted_at, text: CONTACT_OUTCOMES[item.outcome as keyof typeof CONTACT_OUTCOMES] ?? item.outcome, detail: item.notes, by: item.user?.name })) ?? [],
    audit: data?.audit.map((item) => ({ id: item.id, at: item.created_at, text: formatAuditAction(item.action), by: item.user?.name ?? 'System' })) ?? [],
  };
  return (
    <Card>
      <CardHeader><CardTitle>History</CardTitle></CardHeader>
      <CardContent className="space-y-3 text-sm">
        <div className="flex flex-wrap gap-2" role="group" aria-label="History type">
          {(Object.keys(TABS) as Tab[]).map((key) => <Button key={key} size="sm" variant={tab === key ? 'default' : 'outline'} aria-pressed={tab === key} onClick={() => setTab(key)}>{TABS[key]}</Button>)}
        </div>
        {history.isError ? <p role="alert" className="text-danger">The history could not be loaded. <button type="button" className="underline" onClick={() => history.refetch()}>Try again</button></p>
          : history.isPending ? <p className="text-muted-foreground">Loading history...</p>
          : entries[tab].length === 0 ? <p className="text-muted-foreground">Nothing recorded yet.</p> : (
            <ol key={tab} className="animate-fade-in max-h-96 divide-y divide-border overflow-y-auto" tabIndex={0} aria-label={`${TABS[tab]} history`}>
              {entries[tab].map((entry) => (
                <li key={entry.id} className="py-2">
                  <p className="font-medium">{entry.text}</p>
                  {entry.detail && <p className="whitespace-pre-wrap break-words">{entry.detail}</p>}
                  <p className="text-xs text-muted-foreground">{[entry.by, formatDateTime(entry.at, timezone)].filter(Boolean).join(' · ')}</p>
                </li>
              ))}
            </ol>
          )}
      </CardContent>
    </Card>
  );
}
