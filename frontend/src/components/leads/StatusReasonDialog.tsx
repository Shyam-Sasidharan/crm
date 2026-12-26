import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { leadsService, type ConfigurationItem } from '@/services/leads.service';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FormField } from '@/components/forms/FormField';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

interface Props {
  status: ConfigurationItem;
  isSaving: boolean;
  onClose: () => void;
  onConfirm: (extra: Record<string, unknown>) => void;
}

/** Asks for the reason the server requires when a lead is disqualified, or reopened afterwards. */
export function StatusReasonDialog({ status, isSaving, onClose, onConfirm }: Props) {
  const disqualifying = status.lifecycle_category === 'disqualified';
  const [reasonId, setReasonId] = useState('');
  const [text, setText] = useState('');
  const reasons = useQuery({ queryKey: ['lead-config', 'reasons'], queryFn: () => leadsService.configuration('reasons'), enabled: disqualifying });
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{`Change status to ${status.name}`}</DialogTitle>
          <DialogDescription>{disqualifying ? 'Choose why this lead is not going ahead.' : 'A reason is needed when a disqualified lead is reopened.'}</DialogDescription>
        </DialogHeader>
        {disqualifying && (
          <FormField label="Disqualification reason" required>
            <Select value={reasonId} onChange={(event) => setReasonId(event.target.value)}>
              <option value="">Select a reason</option>
              {reasons.data?.filter((item) => item.is_active).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </Select>
          </FormField>
        )}
        <FormField label={disqualifying ? 'Details' : 'Reason'} required={!disqualifying}>
          <Textarea value={text} maxLength={500} onChange={(event) => setText(event.target.value)} />
        </FormField>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancel</Button>
          <Button
            isLoading={isSaving}
            disabled={disqualifying ? !reasonId : !text.trim()}
            onClick={() => onConfirm(disqualifying ? { disqualification_reason_id: Number(reasonId), disqualification_notes: text.trim() || null } : { reason: text.trim() })}
          >
            Change status
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
