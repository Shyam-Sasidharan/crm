import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { useLeadSave } from '@/hooks/useLeadSave';
import { leadsService, type LeadInput } from '@/services/leads.service';
import type { Lead } from '@/types';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/PageHeader';
import { DuplicateDialog } from '@/components/leads/DuplicateDialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { FormField } from '@/components/forms/FormField';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { INTEREST_LEVELS, PRIORITIES, titleCase } from '@/utils/leads';

const TEXT_FIELDS = ['display_name', 'first_name', 'last_name', 'company_name', 'designation', 'email', 'phone', 'alternate_phone', 'whatsapp_number', 'website', 'business_type', 'industry', 'address', 'city',
  'state', 'country_code', 'postal_code', 'requirement_summary', 'estimated_budget_min', 'estimated_budget_max', 'budget_currency', 'expected_start_date', 'expected_completion_date', 'decision_maker', 'preferred_language'] as const;
type TextField = (typeof TEXT_FIELDS)[number];
type FormState = Record<TextField | 'lead_source_id' | 'interest_level' | 'preferred_contact_method' | 'priority' | 'assigned_to' | 'initial_note' | 'campaign_name', string>;

export default function LeadFormPage() {
  const { id } = useParams();
  const leadId = id ? Number(id) : null;
  const lead = useQuery({ queryKey: ['lead', leadId], queryFn: () => leadsService.get(leadId!), enabled: leadId !== null, staleTime: 0, gcTime: 0 });
  if (leadId !== null) {
    if (lead.isError) return <ErrorState onRetry={() => lead.refetch()} />;
    if (!lead.data) return <Skeleton className="h-96 w-full" />;
    return <LeadForm key={leadId} lead={lead.data} />;
  }
  return <LeadForm lead={null} />;
}

function LeadForm({ lead }: { lead: Lead | null }) {
  const navigate = useNavigate();
  const { hasPermission, settings } = useAuth();
  const [form, setForm] = useState<FormState>(() => ({
    ...(Object.fromEntries(TEXT_FIELDS.map((key) => [key, String(lead?.[key] ?? '').slice(0, key.startsWith('expected_') ? 10 : undefined)])) as Record<TextField, string>),
    ...(lead ? {} : { budget_currency: settings?.regional?.currency ?? '' }),
    lead_source_id: String(lead?.lead_source_id ?? ''), interest_level: lead?.interest_level ?? 'unknown', preferred_contact_method: lead?.preferred_contact_method ?? '', priority: 'medium', assigned_to: '', initial_note: '', campaign_name: '',
  }));
  const [interestIds, setInterestIds] = useState<number[]>(lead?.interests?.map((item) => item.id) ?? []);
  const sources = useQuery({ queryKey: ['lead-config', 'sources'], queryFn: leadsService.sources });
  const interests = useQuery({ queryKey: ['lead-config', 'interests'], queryFn: leadsService.interests });
  const people = useQuery({ queryKey: ['lead-assignees'], queryFn: leadsService.assignableUsers, enabled: !lead && hasPermission('leads.assign') });
  const { save, isSaving, payload, duplicates, clearDuplicates, errors } = useLeadSave(lead?.id ?? null, (saved) => navigate(`/leads/${saved.id}`));

  const bind = (key: keyof FormState, upper = false) => ({
    value: form[key],
    onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [key]: upper ? event.target.value.toUpperCase() : event.target.value })),
  });
  const input = (key: keyof FormState, label: string, props: React.ComponentProps<typeof Input> = {}, upper = false) => (
    <FormField label={label} error={errors[key]}><Input {...props} {...bind(key, upper)} /></FormField>
  );
  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    const text = Object.fromEntries(TEXT_FIELDS.map((key) => [key, form[key].trim() || null]));
    save({
      ...text, lead_source_id: Number(form.lead_source_id), interest_level: form.interest_level, preferred_contact_method: form.preferred_contact_method || null, interest_ids: interestIds,
      ...(lead ? {} : {
        priority: form.priority, initial_note: form.initial_note.trim() || null, ...(form.assigned_to ? { assigned_to: Number(form.assigned_to) } : {}),
        ...(form.campaign_name.trim() ? { attribution: { campaign_name: form.campaign_name.trim() } } : {}),
      }),
    });
  };
  const incomplete = (!form.display_name.trim() && !form.company_name.trim()) || ![form.email, form.phone, form.alternate_phone, form.whatsapp_number].some((value) => value.trim()) || !form.lead_source_id;

  return (
    <form onSubmit={submit} noValidate className="space-y-5">
      <PageHeader title={lead ? `Edit ${lead.display_name}` : 'Create lead'} description={lead ? lead.lead_number : 'Enter a name or company, and a phone number or email address. Everything else can wait.'} />
      <Card>
        <CardHeader><CardTitle>Contact</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          {input('display_name', 'Name')}
          {input('company_name', 'Company')}
          {input('first_name', 'First name')}
          {input('last_name', 'Last name')}
          {input('designation', 'Designation')}
          {input('email', 'Email', { type: 'email' })}
          {input('phone', 'Primary phone', { type: 'tel', placeholder: '+91...' })}
          {input('alternate_phone', 'Alternate phone', { type: 'tel' })}
          {input('whatsapp_number', 'WhatsApp number', { type: 'tel' })}
          <FormField label="Preferred contact method">
            <Select {...bind('preferred_contact_method')}><option value="">Not known</option><option value="phone">Phone</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option></Select>
          </FormField>
          {input('preferred_language', 'Preferred language', { maxLength: 20 })}
          {input('website', 'Website', { type: 'url', placeholder: 'https://' })}
          {input('business_type', 'Business type')}
          {input('industry', 'Industry')}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Location</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2"><FormField label="Address" error={errors.address}><Textarea {...bind('address')} /></FormField></div>
          {input('city', 'City')}
          {input('state', 'State')}
          {input('country_code', 'Country code', { maxLength: 2, placeholder: 'IN' }, true)}
          {input('postal_code', 'Postal code')}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Lead</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <FormField label="Lead source" required error={errors.lead_source_id}>
            <Select {...bind('lead_source_id')}>
              <option value="">Select source</option>
              {sources.data?.filter((item) => item.is_active || item.id === lead?.lead_source_id).map((item) => <option key={item.id} value={item.id}>{item.name}{item.is_active ? '' : ' (inactive)'}</option>)}
            </Select>
          </FormField>
          <FormField label="Interest level">
            <Select {...bind('interest_level')}>{INTEREST_LEVELS.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}</Select>
          </FormField>
          {!lead && (
            <>
              <FormField label="Priority"><Select {...bind('priority')}>{PRIORITIES.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}</Select></FormField>
              {hasPermission('leads.assign') && (
                <FormField label="Assign to" error={errors.assigned_to}>
                  <Select {...bind('assigned_to')}>
                    <option value="">Unassigned</option>
                    {people.data?.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
                  </Select>
                </FormField>
              )}
              {input('campaign_name', 'Campaign')}
            </>
          )}
          <fieldset className="sm:col-span-2">
            <legend className="mb-2 text-sm font-medium">Service interests</legend>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
              {interests.data?.filter((item) => item.is_active || interestIds.includes(item.id)).map((item) => (
                <label key={item.id} className="flex items-center gap-2 text-sm">
                  <input type="checkbox" checked={interestIds.includes(item.id)}
                    onChange={(event) => setInterestIds((current) => (event.target.checked ? [...current, item.id] : current.filter((value) => value !== item.id)))} />
                  {item.name}
                </label>
              ))}
            </div>
          </fieldset>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>Requirements</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2"><FormField label="Requirement summary" error={errors.requirement_summary}><Textarea {...bind('requirement_summary')} /></FormField></div>
          {input('estimated_budget_min', 'Budget minimum', { type: 'number', min: 0 })}
          {input('estimated_budget_max', 'Budget maximum', { type: 'number', min: 0 })}
          {input('budget_currency', 'Currency', { maxLength: 3 }, true)}
          {input('decision_maker', 'Decision maker')}
          {input('expected_start_date', 'Expected start', { type: 'date' })}
          {input('expected_completion_date', 'Expected completion', { type: 'date' })}
          {!lead && <div className="sm:col-span-2"><FormField label="Initial note" error={errors.initial_note}><Textarea {...bind('initial_note')} /></FormField></div>}
        </CardContent>
      </Card>
      <div className="flex justify-end gap-2">
        <Button type="button" variant="outline" onClick={() => navigate(lead ? `/leads/${lead.id}` : '/leads')}>Cancel</Button>
        <Button type="submit" isLoading={isSaving} disabled={incomplete}>{lead ? 'Save changes' : 'Create lead'}</Button>
      </div>
      <DialogPresence>{duplicates && <DuplicateDialog result={duplicates} isSaving={isSaving} onClose={clearDuplicates}
        onOverride={(reason) => save({ ...(payload as LeadInput), override_duplicate: true, duplicate_override_reason: reason })} />}</DialogPresence>
    </form>
  );
}
