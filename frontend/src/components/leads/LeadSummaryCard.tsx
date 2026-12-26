import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { leadsService } from '@/services/leads.service';
import type { DashboardSummary } from '@/types';
import { QuickAddLeadDialog } from '@/components/leads/QuickAddLeadDialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

/** Lead figures, newest leads and shortcuts on the main dashboard, for people who may see leads. */
export function LeadSummaryCard({ metrics }: { metrics: NonNullable<DashboardSummary['lead_metrics']> }) {
  const { hasPermission } = useAuth();
  const [adding, setAdding] = useState(false);
  const recent = useQuery({ queryKey: ['leads', 'recent'], queryFn: () => leadsService.list({ per_page: 5, sort: 'created_at', direction: 'desc' }) });
  return (
    <Card className="animate-rise">
      <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 pb-3">
        <div>
          <CardTitle>Leads</CardTitle>
          <CardDescription>Active leads you can see, all dates</CardDescription>
        </div>
        <div className="flex flex-wrap gap-2">
          {hasPermission('leads.create') && <Button size="sm" onClick={() => setAdding(true)}>Quick add lead</Button>}
          <Button asChild variant="outline" size="sm"><Link to="/leads">View leads</Link></Button>
          <Button asChild variant="outline" size="sm"><Link to="/leads/dashboard">Lead dashboard</Link></Button>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          {([['Active leads', metrics.total_active], ['New leads', metrics.new], ['Unassigned leads', metrics.unassigned], ['Qualified leads', metrics.qualified]] as const).map(([label, value]) => (
            <div key={label}>
              <dt className="text-xs text-muted-foreground">{label}</dt>
              <dd className="mt-1 text-2xl font-semibold">{value}</dd>
            </div>
          ))}
        </dl>
        {Boolean(recent.data?.data.length) && (
          <ul aria-label="Newest leads" className="animate-fade-in divide-y divide-border border-t border-border text-sm">
            {recent.data?.data.map((lead) => (
              <li key={lead.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <Link className="font-medium text-primary underline-offset-2 hover:underline" to={`/leads/${lead.id}`}>{lead.display_name}</Link>
                <Badge>{lead.status?.name}</Badge>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
      <DialogPresence>{adding && <QuickAddLeadDialog onClose={() => setAdding(false)} />}</DialogPresence>
    </Card>
  );
}
