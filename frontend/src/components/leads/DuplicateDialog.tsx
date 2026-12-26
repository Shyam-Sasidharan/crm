import { useState } from 'react';
import { Link } from 'react-router-dom';
import type { DuplicateResult } from '@/services/leads.service';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FormField } from '@/components/forms/FormField';
import { Textarea } from '@/components/ui/textarea';

interface Props {
  result: DuplicateResult;
  isSaving: boolean;
  onClose: () => void;
  onOverride: (reason: string) => void;
}

export function DuplicateDialog({ result, isSaving, onClose, onOverride }: Props) {
  const [reason, setReason] = useState('');
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Possible duplicate</DialogTitle>
          <DialogDescription>A lead with the same contact details already exists. Nothing has been saved yet.</DialogDescription>
        </DialogHeader>
        {result.matches.length > 0 && (
          <ul className="divide-y divide-border rounded-md border border-border text-sm">
            {result.matches.map((lead) => (
              <li key={lead.id} className="p-3">
                <Link className="font-medium text-primary underline-offset-2 hover:underline" to={`/leads/${lead.id}`}>{lead.display_name}</Link>{' '}
                <span className="text-muted-foreground">{lead.lead_number}</span> {lead.archived && <Badge variant="neutral">Archived</Badge>}
                <p className="text-xs text-muted-foreground">{[lead.company_name, lead.email, lead.phone].filter(Boolean).join(' · ')}</p>
              </li>
            ))}
          </ul>
        )}
        {result.restricted_count > 0 && (
          <p className="text-sm text-muted-foreground">
            {result.restricted_count} matching {result.restricted_count === 1 ? 'lead belongs' : 'leads belong'} to a colleague. Ask your manager about {result.restricted_count === 1 ? 'it' : 'them'}.
          </p>
        )}
        {result.can_override && (
          <FormField label="Reason for keeping a separate lead" required>
            <Textarea value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
          </FormField>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Go back</Button>
          {result.can_override && <Button isLoading={isSaving} disabled={!reason.trim()} onClick={() => onOverride(reason.trim())}>Save as separate lead</Button>}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
