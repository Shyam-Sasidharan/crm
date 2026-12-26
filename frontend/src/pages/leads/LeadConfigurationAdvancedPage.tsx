import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pencil } from 'lucide-react';
import { toast } from 'sonner';
import { leadsService, type ConfigurationItem, type ConfigurationType } from '@/services/leads.service';
import { ErrorState } from '@/components/common/ErrorState';
import { PageHeader } from '@/components/common/PageHeader';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { getApiErrorMessage } from '@/utils/errors';

const TYPES: Record<ConfigurationType, { label: string; item: string }> = {
  sources: { label: 'Sources', item: 'source' }, statuses: { label: 'Statuses', item: 'status' }, interests: { label: 'Interests', item: 'interest' }, reasons: { label: 'Disqualification reasons', item: 'reason' },
};
const STAGES = { new: 'New', open: 'Open', qualified: 'Qualified', on_hold: 'On hold', disqualified: 'Disqualified' };
const empty = { name: '', description: '', color: '#2563eb', lifecycle_category: 'open', sort_order: '0' };

export default function LeadConfigurationAdvancedPage() {
  const client = useQueryClient();
  const [type, setType] = useState<ConfigurationType>('sources');
  const [form, setForm] = useState(empty);
  const [editing, setEditing] = useState<ConfigurationItem | null>(null);
  const query = useQuery({ queryKey: ['lead-config', type], queryFn: () => leadsService.configuration(type) });
  const reset = () => { setForm(empty); setEditing(null); };
  const mutation = useMutation({
    mutationFn: ({ id, payload }: { id?: number; payload: Record<string, unknown>; done?: () => void }) => (id ? leadsService.updateConfiguration(type, id, payload) : leadsService.createConfiguration(type, payload)),
    onSuccess: (_item, { done }) => {
      done?.();
      client.invalidateQueries({ queryKey: ['lead-config'] });
      toast.success('Lead configuration saved.');
    },
    onError: (error) => toast.error(getApiErrorMessage(error)),
  });
  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    const { lifecycle_category, ...rest } = form;
    const payload = { ...rest, name: form.name.trim(), description: form.description.trim() || null, sort_order: Number(form.sort_order) || 0, ...(type === 'statuses' ? { lifecycle_category } : {}) };
    mutation.mutate({ id: editing?.id, payload, done: reset });
  };
  const bind = (key: keyof typeof empty) => ({ value: form[key], onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [key]: event.target.value })) });

  return (
    <div className="space-y-5">
      <PageHeader title="Lead configuration" description="Lists used by lead forms, filters and imports. Entries already in use can be deactivated, not deleted." />
      <div className="flex flex-wrap gap-2" role="group" aria-label="Configuration list">
        {(Object.keys(TYPES) as ConfigurationType[]).map((key) => <Button key={key} variant={type === key ? 'default' : 'outline'} aria-pressed={type === key} onClick={() => { setType(key); reset(); }}>{TYPES[key].label}</Button>)}
      </div>
      <Card>
        <CardHeader><CardTitle>{editing ? `Edit ${editing.name}` : `Add a ${TYPES[type].item}`}</CardTitle></CardHeader>
        <CardContent>
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
            <FormField label="Name" required><Input maxLength={120} {...bind('name')} /></FormField>
            <FormField label="Display order"><Input type="number" min={0} {...bind('sort_order')} /></FormField>
            <FormField label="Description"><Textarea maxLength={1000} {...bind('description')} /></FormField>
            <div className="grid gap-3">
              <FormField label="Color"><Input type="color" {...bind('color')} /></FormField>
              {type === 'statuses' && (
                <FormField label="Stage" hint={editing?.is_system ? 'The stage of a built-in status is fixed.' : undefined}>
                  <Select disabled={editing?.is_system} {...bind('lifecycle_category')}>{Object.entries(STAGES).map(([value, name]) => <option key={value} value={value}>{name}</option>)}</Select>
                </FormField>
              )}
            </div>
            <div className="flex gap-2 sm:col-span-2">
              <Button type="submit" disabled={!form.name.trim()} isLoading={mutation.isPending}>{editing ? 'Save changes' : `Add ${TYPES[type].item}`}</Button>
              {editing && <Button type="button" variant="outline" onClick={reset}>Cancel</Button>}
            </div>
          </form>
        </CardContent>
      </Card>
      {query.isError ? <ErrorState message={getApiErrorMessage(query.error)} onRetry={() => query.refetch()} /> : (
        <Card>
          <CardHeader><CardTitle>{TYPES[type].label}</CardTitle></CardHeader>
          <CardContent>
            <ul className="divide-y divide-border text-sm">
              {query.data?.map((item) => (
                <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                  <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 font-medium">
                      {item.color && <span aria-hidden="true" className="h-3 w-3 rounded-full border border-border" style={{ backgroundColor: item.color }} />}
                      {item.name}
                      {item.is_default && <Badge>Default</Badge>}
                      {item.lifecycle_category && <Badge variant="neutral">{STAGES[item.lifecycle_category]}</Badge>}
                      {!item.is_active && <Badge variant="warning">Inactive</Badge>}
                    </p>
                    <p className="text-xs text-muted-foreground">{item.leads_count ?? 0} leads · order {item.sort_order}{item.description ? ` · ${item.description}` : ''}</p>
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" aria-label={`Edit ${item.name}`} onClick={() => {
                      setEditing(item);
                      setForm({ name: item.name, description: item.description ?? '', color: item.color ?? empty.color, lifecycle_category: item.lifecycle_category ?? 'open', sort_order: String(item.sort_order) });
                    }}><Pencil className="h-3 w-3" />Edit</Button>
                    {type === 'statuses' && !item.is_default && item.is_active && item.lifecycle_category !== 'disqualified' && (
                      <Button size="sm" variant="outline" aria-label={`Make ${item.name} the default`} disabled={mutation.isPending} onClick={() => mutation.mutate({ id: item.id, payload: { is_default: true } })}>Make default</Button>
                    )}
                    {!(item.is_active && (item.is_default || item.is_system) && type === 'statuses') && (
                      <Button size="sm" variant="outline" aria-label={`${item.is_active ? 'Deactivate' : 'Activate'} ${item.name}`} disabled={mutation.isPending} onClick={() => mutation.mutate({ id: item.id, payload: { is_active: !item.is_active } })}>{item.is_active ? 'Deactivate' : 'Activate'}</Button>
                    )}
                  </div>
                </li>
              ))}
              {query.data?.length === 0 && <li className="py-6 text-center text-muted-foreground">Nothing here yet.</li>}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  );
}
