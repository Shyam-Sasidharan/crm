import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Copy, Mail, MessageCircle, Pencil, Phone } from 'lucide-react';
import { toast } from 'sonner';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type ConfigurationItem } from '@/services/leads.service';
import type { Lead } from '@/types';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/PageHeader';
import { LeadHistoryCard } from '@/components/leads/LeadHistoryCard';
import { LeadNotesCard } from '@/components/leads/LeadNotesCard';
import { StatusReasonDialog } from '@/components/leads/StatusReasonDialog';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { getApiErrorMessage } from '@/utils/errors';
import { formatDate, formatDateTime } from '@/utils/format';
import { CONTACT_OUTCOMES, INTEREST_LEVELS, PRIORITIES, titleCase, whatsappLink } from '@/utils/leads';

const ATTRIBUTION = ['platform', 'campaign_name', 'campaign_id', 'ad_set_name', 'ad_set_id', 'ad_name', 'ad_id', 'form_name', 'form_id', 'attribution_type', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
const REFRESH = ['lead', 'leads', 'lead-history', 'leads-dashboard', 'dashboard'];

export default function LeadDetailsActionsPage() {
  const leadId = Number(useParams().id);
  const lead = useQuery({ queryKey: ['lead', leadId], queryFn: () => leadsService.get(leadId) });
  if (lead.isError) return <ErrorState title="This lead could not be opened" message={getApiErrorMessage(lead.error)} onRetry={() => lead.refetch()} />;
  if (!lead.data) return <div className="space-y-4"><Skeleton className="h-8 w-64" /><Skeleton className="h-72 w-full" /></div>;
  return <LeadDetails key={leadId} lead={lead.data} />;
}

function LeadDetails({ lead }: { lead: Lead }) {
  const { hasPermission, timezone } = useAuth();
  const client = useQueryClient();
  const [reasonFor, setReasonFor] = useState<ConfigurationItem | null>(null);
  const [archiving, setArchiving] = useState(false);
  const [archiveReason, setArchiveReason] = useState('');
  const [outcome, setOutcome] = useState('');
  const [outcomeNotes, setOutcomeNotes] = useState('');
  const archived = Boolean(lead.archived_at);
  const can = (permission: string) => !archived && hasPermission(permission);
  const statuses = useQuery({ queryKey: ['lead-config', 'statuses'], queryFn: leadsService.statuses, enabled: can('leads.change_status') });
  const people = useQuery({ queryKey: ['lead-assignees'], queryFn: leadsService.assignableUsers, enabled: can('leads.assign') });
  const action = useMutation({
    mutationFn: ({ run }: { run: () => Promise<unknown>; message: string; done?: () => void }) => run(),
    onSuccess: (_result, { message, done }) => {
      REFRESH.forEach((key) => client.invalidateQueries({ queryKey: [key] }));
      toast.success(message);
      done?.();
    },
    onError: (error) => toast.error(getApiErrorMessage(error)),
  });
  const run = (message: string, request: () => Promise<unknown>, done?: () => void) => action.mutate({ run: request, message, done });
  const changeStatus = (id: number) => {
    const status = statuses.data?.find((item) => item.id === id);
    if (!status) return;
    if (status.lifecycle_category === 'disqualified' || lead.status?.lifecycle_category === 'disqualified') setReasonFor(status);
    else run('Status changed.', () => leadsService.status(lead.id, id));
  };
  const phone = lead.phone || lead.alternate_phone;
  const whatsapp = whatsappLink(lead.whatsapp_number || lead.phone);
  const budget = [lead.estimated_budget_min, lead.estimated_budget_max].filter(Boolean).map((value) => Number(value).toLocaleString('en-IN')).join(' to ');
  const attribution = lead.source_metadata?.[0];
  const campaign = [...ATTRIBUTION.map((key) => [key, attribution?.[key]] as const), ['external_lead_id', lead.external_lead_id] as const].filter(([, value]) => value);

  return (
    <div className="space-y-5">
      <PageHeader title={lead.display_name} description={`${lead.lead_number} · added ${formatDateTime(lead.created_at, timezone)}${lead.creator ? ` by ${lead.creator.name}` : ''}`} actions={
        <>
          <Button size="sm" variant="outline" asChild><Link to="/leads"><ArrowLeft className="h-4 w-4" />Back to leads</Link></Button>
          {phone && <Button size="sm" variant="outline" asChild><a href={`tel:${phone.replace(/[^\d+]/g, '')}`}><Phone className="h-4 w-4" />Call</a></Button>}
          {whatsapp && <Button size="sm" variant="outline" asChild><a href={whatsapp} target="_blank" rel="noopener noreferrer"><MessageCircle className="h-4 w-4" />WhatsApp</a></Button>}
          {lead.email && <Button size="sm" variant="outline" asChild><a href={`mailto:${encodeURIComponent(lead.email).replace('%40', '@')}`}><Mail className="h-4 w-4" />Email</a></Button>}
          {can('leads.update') && <Button size="sm" asChild><Link to={`/leads/${lead.id}/edit`}><Pencil className="h-4 w-4" />Edit</Link></Button>}
          {can('leads.archive') && <Button size="sm" variant="danger" onClick={() => setArchiving(true)}>Archive</Button>}
        </>
      } />
      {archived && (
        <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-warning/30 bg-warning-soft p-3 text-sm">
          <span>This lead was archived on {formatDate(lead.archived_at, timezone)}. Restore it to make changes.</span>
          {hasPermission('leads.archive') && <Button size="sm" isLoading={action.isPending} onClick={() => run('Lead restored.', () => leadsService.restore(lead.id))}>Restore lead</Button>}
        </div>
      )}
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>Overview</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-3">
              {can('leads.change_status') ? (
                <FormField label="Status"><Select value={lead.lead_status_id} disabled={action.isPending} onChange={(event) => changeStatus(Number(event.target.value))}>
                  {!statuses.data && <option value={lead.lead_status_id}>{lead.status?.name}</option>}
                  {statuses.data?.filter((item) => item.is_active || item.id === lead.lead_status_id).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </Select></FormField>
              ) : <Fact label="Status"><Badge>{lead.status?.name}</Badge></Fact>}
              {can('leads.change_priority') ? (
                <FormField label="Priority"><Select value={lead.priority} disabled={action.isPending} onChange={(event) => { const { value } = event.target; run('Priority changed.', () => leadsService.priority(lead.id, value)); }}>
                  {PRIORITIES.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}
                </Select></FormField>
              ) : <Fact label="Priority">{titleCase(lead.priority)}</Fact>}
              {can('leads.assign') ? (
                <FormField label="Assigned to"><Select value={lead.assignee?.id ?? ''} disabled={action.isPending} onChange={(event) => {
                  const id = event.target.value ? Number(event.target.value) : null;
                  run(id ? 'Lead assigned.' : 'Lead unassigned.', () => leadsService.assign(lead.id, id));
                }}>
                  <option value="">Unassigned</option>
                  {lead.assignee && !people.data?.some((person) => person.id === lead.assignee?.id) && <option value={lead.assignee.id}>{lead.assignee.name}</option>}
                  {people.data?.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
                </Select></FormField>
              ) : <Fact label="Assigned to">{lead.assignee?.name ?? 'Unassigned'}</Fact>}
            </div>
            {lead.disqualification_reason && <Fact label="Disqualified because">{lead.disqualification_reason.name}{lead.disqualification_notes && `: ${lead.disqualification_notes}`}</Fact>}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Fact label="Company">{lead.company_name}</Fact>
              <Fact label="Designation">{lead.designation}</Fact>
              <Fact label="Email">{lead.email && <Copyable value={lead.email} name="email" />}</Fact>
              <Fact label="Phone">{lead.phone && <Copyable value={lead.phone} name="phone" />}{lead.alternate_phone && <Copyable value={lead.alternate_phone} name="alternate phone" />}</Fact>
              <Fact label="WhatsApp">{lead.whatsapp_number}</Fact>
              <Fact label="Website">{lead.website && /^https?:\/\//i.test(lead.website) ? <a className="text-primary underline" href={lead.website} target="_blank" rel="noopener noreferrer">{lead.website}</a> : lead.website}</Fact>
              <Fact label="Business">{[lead.business_type, lead.industry].filter(Boolean).join(', ')}</Fact>
              <Fact label="Location">{[lead.address, lead.city, lead.state, lead.postal_code, lead.country_code].filter(Boolean).join(', ')}</Fact>
              <Fact label="Source">{[lead.source?.name, attribution?.campaign_name as string | undefined].filter(Boolean).join(' · ')}</Fact>
              <Fact label="Preferred contact">{[lead.preferred_contact_method && titleCase(lead.preferred_contact_method), lead.preferred_language].filter(Boolean).join(', ')}</Fact>
              <Fact label="Last contacted">{lead.last_contacted_at ? formatDateTime(lead.last_contacted_at, timezone) : 'Not yet'}</Fact>
              <Fact label="Service interests">{lead.interests?.map((item) => item.name).join(', ')}</Fact>
              <Fact label="Expected dates">{[lead.expected_start_date, lead.expected_completion_date].filter(Boolean).map((value) => formatDate(value, 'UTC')).join(' to ')}</Fact>
            </div>
            {campaign.length > 0 && (
              <details className="text-sm">
                <summary className="cursor-pointer text-primary">Campaign details</summary>
                <div className="mt-3 grid gap-4 sm:grid-cols-2">{campaign.map(([key, value]) => <Fact key={key} label={titleCase(key)}>{String(value)}</Fact>)}</div>
              </details>
            )}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>Qualification</CardTitle></CardHeader>
          <CardContent>
            {can('leads.qualify') ? (
              <QualificationForm key={qualificationKey(lead)} lead={lead} isSaving={action.isPending} onSave={(payload) => run('Qualification saved.', () => leadsService.qualification(lead.id, payload))} />
            ) : (
              <div className="grid gap-4 sm:grid-cols-2">
                <Fact label="Score">{lead.qualification_score ?? ''}</Fact>
                <Fact label="Interest level">{titleCase(lead.interest_level)}</Fact>
                <Fact label="Budget">{budget && `${lead.budget_currency ?? ''} ${budget}`}</Fact>
                <Fact label="Decision maker">{lead.decision_maker}</Fact>
                <div className="sm:col-span-2"><Fact label="Requirement">{lead.requirement_summary}</Fact></div>
              </div>
            )}
          </CardContent>
        </Card>
        <div className="space-y-5">
          {can('leads.contact_outcomes') && (
            <Card>
              <CardHeader><CardTitle>Record a contact attempt</CardTitle></CardHeader>
              <CardContent className="space-y-3">
                <FormField label="Outcome"><Select value={outcome} onChange={(event) => setOutcome(event.target.value)}>
                  <option value="">Select an outcome</option>
                  {Object.entries(CONTACT_OUTCOMES).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
                </Select></FormField>
                <FormField label="Contact notes"><Textarea maxLength={10000} value={outcomeNotes} onChange={(event) => setOutcomeNotes(event.target.value)} /></FormField>
                <Button size="sm" disabled={!outcome} isLoading={action.isPending} onClick={() => run('Contact recorded.', () => leadsService.contactOutcome(lead.id, outcome, outcomeNotes.trim() || undefined), () => { setOutcome(''); setOutcomeNotes(''); })}>Record contact</Button>
              </CardContent>
            </Card>
          )}
          <LeadNotesCard leadId={lead.id} canAdd={can('leads.notes')} />
        </div>
        <LeadHistoryCard leadId={lead.id} />
      </div>
      <DialogPresence>{reasonFor && <StatusReasonDialog status={reasonFor} isSaving={action.isPending} onClose={() => setReasonFor(null)}
        onConfirm={(extra) => run('Status changed.', () => leadsService.status(lead.id, reasonFor.id, extra), () => setReasonFor(null))} />}</DialogPresence>
      <Dialog open={archiving} onOpenChange={setArchiving}>
        <DialogContent>
          <DialogHeader><DialogTitle>Archive this lead?</DialogTitle><DialogDescription>It leaves the lead lists and dashboards. You can restore it from Archived Leads.</DialogDescription></DialogHeader>
          <FormField label="Archive reason"><Input maxLength={500} value={archiveReason} onChange={(event) => setArchiveReason(event.target.value)} /></FormField>
          <DialogFooter>
            <Button variant="outline" onClick={() => setArchiving(false)}>Cancel</Button>
            <Button variant="danger" isLoading={action.isPending} onClick={() => run('Lead archived.', () => leadsService.archive(lead.id, archiveReason.trim() || undefined), () => setArchiving(false))}>Archive lead</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

/** The form restarts only when its own stored values change, so another action on the page never discards what is being typed. */
const qualificationKey = (lead: Lead) => JSON.stringify([lead.qualification_score, lead.interest_level, lead.requirement_summary, lead.estimated_budget_min, lead.estimated_budget_max, lead.budget_currency, lead.decision_maker]);

function Copyable({ value, name }: { value: string; name: string }) {
  const copy = () => navigator.clipboard.writeText(value).then(() => toast.success('Copied.'), () => toast.error('Copying is blocked by the browser.'));
  return <span className="flex items-center gap-1 break-all">{value}<Button size="sm" variant="ghost" aria-label={`Copy ${name}`} onClick={copy}><Copy className="h-3.5 w-3.5" /></Button></span>;
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return <div className="min-w-0 text-sm"><p className="text-xs text-muted-foreground">{label}</p><div className="whitespace-pre-wrap break-words">{children || '—'}</div></div>;
}

function QualificationForm({ lead, isSaving, onSave }: { lead: Lead; isSaving: boolean; onSave: (payload: Record<string, unknown>) => void }) {
  const [form, setForm] = useState({
    qualification_score: String(lead.qualification_score ?? ''), interest_level: lead.interest_level, requirement_summary: lead.requirement_summary ?? '',
    estimated_budget_min: lead.estimated_budget_min ?? '', estimated_budget_max: lead.estimated_budget_max ?? '', budget_currency: lead.budget_currency ?? '', decision_maker: lead.decision_maker ?? '',
  });
  const bind = (key: keyof typeof form) => ({ value: form[key], onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [key]: event.target.value })) });
  const score = Number(form.qualification_score);
  const scoreError = form.qualification_score && (!Number.isInteger(score) || score < 0 || score > 100) ? 'Enter a whole number from 0 to 100.' : undefined;
  const budgetError = form.estimated_budget_min && form.estimated_budget_max && Number(form.estimated_budget_max) < Number(form.estimated_budget_min) ? 'This must be at least the minimum.' : undefined;
  return (
    <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(event) => {
      event.preventDefault();
      onSave(Object.fromEntries(Object.entries({ ...form, budget_currency: form.budget_currency.toUpperCase() }).map(([key, value]) => [key, value.trim() || null])));
    }}>
      <FormField label="Score (0–100)" error={scoreError}><Input type="number" min={0} max={100} {...bind('qualification_score')} /></FormField>
      <FormField label="Interest level"><Select {...bind('interest_level')}>{INTEREST_LEVELS.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}</Select></FormField>
      <FormField label="Budget minimum"><Input type="number" min={0} {...bind('estimated_budget_min')} /></FormField>
      <FormField label="Budget maximum" error={budgetError}><Input type="number" min={0} {...bind('estimated_budget_max')} /></FormField>
      <FormField label="Currency"><Input maxLength={3} {...bind('budget_currency')} /></FormField>
      <FormField label="Decision maker"><Input maxLength={180} {...bind('decision_maker')} /></FormField>
      <div className="sm:col-span-2"><FormField label="Requirements"><Textarea maxLength={10000} {...bind('requirement_summary')} /></FormField></div>
      <div><Button type="submit" size="sm" isLoading={isSaving} disabled={Boolean(scoreError || budgetError)}>Save qualification</Button></div>
    </form>
  );
}
