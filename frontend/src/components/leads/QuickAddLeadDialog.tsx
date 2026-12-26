import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '@/hooks/useAuth';
import { useLeadSave } from '@/hooks/useLeadSave';
import { leadsService, type LeadInput } from '@/services/leads.service';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FormField } from '@/components/forms/FormField';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { DuplicateDialog } from '@/components/leads/DuplicateDialog';

const empty = { display_name: '', company_name: '', phone: '', email: '', lead_source_id: '', interest_id: '', assigned_to: '', requirement_summary: '' };

export function QuickAddLeadDialog({ onClose }: { onClose: () => void }) {
  const navigate = useNavigate();
  const { hasPermission } = useAuth();
  const [form, setForm] = useState(empty);
  const sources = useQuery({ queryKey: ['lead-config', 'sources'], queryFn: leadsService.sources });
  const interests = useQuery({ queryKey: ['lead-config', 'interests'], queryFn: leadsService.interests });
  const people = useQuery({ queryKey: ['lead-assignees'], queryFn: leadsService.assignableUsers, enabled: hasPermission('leads.assign') });
  const { save, isSaving, payload, duplicates, clearDuplicates, errors } = useLeadSave(null, (lead) => {
    onClose();
    navigate(`/leads/${lead.id}`);
  });
  const field = (key: keyof typeof empty) => ({ value: form[key], onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [key]: event.target.value })) });
  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    const { interest_id, assigned_to, lead_source_id, ...text } = form;
    save({ ...text, lead_source_id: Number(lead_source_id), interest_ids: interest_id ? [Number(interest_id)] : [], ...(assigned_to ? { assigned_to: Number(assigned_to) } : {}) });
  };
  if (duplicates) {
    return <DuplicateDialog result={duplicates} isSaving={isSaving} onClose={clearDuplicates}
      onOverride={(reason) => save({ ...(payload as LeadInput), override_duplicate: true, duplicate_override_reason: reason })} />;
  }
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Quick add lead</DialogTitle>
          <DialogDescription>Enter a name or company, and a phone number or email address.</DialogDescription>
        </DialogHeader>
        <form onSubmit={submit} noValidate className="grid gap-3 sm:grid-cols-2">
          <FormField label="Name" error={errors.display_name}><Input {...field('display_name')} /></FormField>
          <FormField label="Company" error={errors.company_name}><Input {...field('company_name')} /></FormField>
          <FormField label="Phone" error={errors.phone}><Input type="tel" placeholder="+91..." {...field('phone')} /></FormField>
          <FormField label="Email" error={errors.email}><Input type="email" {...field('email')} /></FormField>
          <FormField label="Lead source" required error={errors.lead_source_id}>
            <Select {...field('lead_source_id')}>
              <option value="">Select source</option>
              {sources.data?.filter((item) => item.is_active).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </Select>
          </FormField>
          <FormField label="Service interest">
            <Select {...field('interest_id')}>
              <option value="">Not known</option>
              {interests.data?.filter((item) => item.is_active).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </Select>
          </FormField>
          {hasPermission('leads.assign') && (
            <FormField label="Assign to" error={errors.assigned_to}>
              <Select {...field('assigned_to')}>
                <option value="">Unassigned</option>
                {people.data?.map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
              </Select>
            </FormField>
          )}
          <div className="sm:col-span-2"><FormField label="Requirement"><Textarea {...field('requirement_summary')} /></FormField></div>
          <DialogFooter className="sm:col-span-2">
            <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
            <Button type="submit" isLoading={isSaving} disabled={(!form.display_name.trim() && !form.company_name.trim()) || (!form.phone.trim() && !form.email.trim()) || !form.lead_source_id}>Add lead</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
