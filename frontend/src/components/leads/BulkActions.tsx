import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type BulkResult, type ConfigurationItem, type LeadFilters } from '@/services/leads.service';
import { ConfirmDialog } from '@/components/common/ConfirmDialog';
import { StatusReasonDialog } from '@/components/leads/StatusReasonDialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { Select } from '@/components/ui/select';
import { getApiErrorMessage } from '@/utils/errors';
import { PRIORITIES, titleCase } from '@/utils/leads';

type Operation = 'assign' | 'status' | 'priority' | 'archive';
interface Pending { operation: Operation; payload: Record<string, unknown>; label: string }
interface Props {
  selected: number[];
  allMatching: boolean;
  total: number;
  filters: LeadFilters;
  statuses: ConfigurationItem[];
  people: Array<{ id: number; name: string }>;
  onSelectAllMatching: () => void;
  onDone: () => void;
}

export function BulkActions({ selected, allMatching, total, filters, statuses, people, onSelectAllMatching, onDone }: Props) {
  const { hasPermission } = useAuth();
  const client = useQueryClient();
  const [pending, setPending] = useState<Pending | null>(null);
  const [disqualify, setDisqualify] = useState<ConfigurationItem | null>(null);
  const [result, setResult] = useState<BulkResult | null>(null);
  const count = allMatching ? total : selected.length;
  const mutation = useMutation({
    mutationFn: ({ operation, payload }: Pending) => leadsService.bulk(operation, { ...payload, ...(allMatching ? { select_all: true, filters } : { lead_ids: selected }) }),
    onSuccess: (outcome) => {
      ['leads', 'lead', 'leads-dashboard', 'dashboard'].forEach((key) => client.invalidateQueries({ queryKey: [key] }));
      setPending(null);
      setDisqualify(null);
      if (outcome.failed_count || outcome.skipped_count) setResult(outcome);
      else {
        toast.success(`${outcome.affected} ${outcome.affected === 1 ? 'lead' : 'leads'} updated.`);
        onDone();
      }
    },
    onError: (error) => {
      setPending(null);
      toast.error(getApiErrorMessage(error));
    },
  });
  const pick = (id: string) => {
    const status = statuses.find((item) => item.id === Number(id));
    if (status?.lifecycle_category === 'disqualified') setDisqualify(status);
    else if (status) setPending({ operation: 'status', payload: { lead_status_id: status.id }, label: `change the status to ${status.name}` });
  };

  return (
    <div className="animate-panel-in flex flex-wrap items-center gap-2 rounded-md bg-surface-muted p-2 text-sm" role="region" aria-label="Bulk actions">
      <span className="font-medium">{count} selected</span>
      {!allMatching && total > selected.length && <Button size="sm" variant="ghost" onClick={onSelectAllMatching}>Select all {total} matching</Button>}
      {hasPermission('leads.change_priority') && (
        <div className="w-36">
          <Select aria-label="Bulk priority" value="" onChange={(event) => setPending({ operation: 'priority', payload: { priority: event.target.value }, label: `set the priority to ${event.target.value}` })}>
            <option value="">Set priority</option>
            {PRIORITIES.map((value) => <option key={value} value={value}>{titleCase(value)}</option>)}
          </Select>
        </div>
      )}
      {hasPermission('leads.change_status') && (
        <div className="w-40">
          <Select aria-label="Bulk status" value="" onChange={(event) => pick(event.target.value)}>
            <option value="">Set status</option>
            {statuses.filter((item) => item.is_active).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </Select>
        </div>
      )}
      {hasPermission('leads.assign') && (
        <div className="w-44">
          <Select aria-label="Bulk assignment" value="" onChange={(event) => {
            const person = people.find((item) => item.id === Number(event.target.value));
            setPending({ operation: 'assign', payload: { assigned_to: person?.id ?? null }, label: person ? `assign them to ${person.name}` : 'remove the assignee' });
          }}>
            <option value="">Assign to</option>
            <option value="none">Unassigned</option>
            {people.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </Select>
        </div>
      )}
      {hasPermission('leads.archive') && <Button size="sm" variant="outline" onClick={() => setPending({ operation: 'archive', payload: {}, label: 'archive them' })}>Archive selected</Button>}
      <Button size="sm" variant="ghost" onClick={onDone}>Clear selection</Button>

      <ConfirmDialog
        open={pending !== null}
        onOpenChange={(open) => !open && setPending(null)}
        title={`Change ${count} ${count === 1 ? 'lead' : 'leads'}?`}
        description={`This will ${pending?.label ?? ''}.${pending?.operation === 'archive' ? ' Archived leads can be restored later.' : ''}`}
        confirmLabel="Apply"
        variant={pending?.operation === 'archive' ? 'danger' : 'default'}
        isLoading={mutation.isPending}
        onConfirm={() => pending && mutation.mutate(pending)}
      />
      <DialogPresence>{disqualify && (
        <StatusReasonDialog status={disqualify} isSaving={mutation.isPending} onClose={() => setDisqualify(null)}
          onConfirm={(extra) => mutation.mutate({ operation: 'status', payload: { lead_status_id: disqualify.id, ...extra }, label: '' })} />
      )}</DialogPresence>
      {result && (
        <Dialog open onOpenChange={(open) => { if (!open) { setResult(null); onDone(); } }}>
          <DialogContent>
            <DialogHeader>
              <DialogTitle>Bulk change finished</DialogTitle>
              <DialogDescription>{result.affected} updated, {result.skipped_count} skipped, {result.failed_count} failed.</DialogDescription>
            </DialogHeader>
            <ul className="max-h-60 divide-y divide-border overflow-y-auto text-sm" tabIndex={0} aria-label="Leads that were not changed">
              {[...result.failed, ...result.skipped].map((item) => <li key={item.id} className="py-2"><span className="font-medium">{item.lead_number ?? `Lead ${item.id}`}</span>: {item.reason}</li>)}
            </ul>
            <DialogFooter><Button onClick={() => { setResult(null); onDone(); }}>Close</Button></DialogFooter>
          </DialogContent>
        </Dialog>
      )}
    </div>
  );
}
