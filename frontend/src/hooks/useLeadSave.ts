import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { toast } from 'sonner';
import { leadsService, type DuplicateResult, type LeadInput } from '@/services/leads.service';
import type { ApiErrorPayload, Lead } from '@/types';
import { getApiErrorMessage } from '@/utils/errors';
import { duplicatesFrom } from '@/utils/leads';

/** Creates or edits a lead, holding on to the entered values when the server reports a duplicate. */
export function useLeadSave(leadId: number | null, onSaved: (lead: Lead) => void) {
  const client = useQueryClient();
  const [duplicates, setDuplicates] = useState<DuplicateResult | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const mutation = useMutation({
    mutationFn: (payload: LeadInput) => (leadId ? leadsService.update(leadId, payload) : leadsService.create(payload)),
    onSuccess: (lead) => {
      setDuplicates(null);
      setErrors({});
      ['leads', 'lead', 'leads-dashboard', 'dashboard', 'lead-history', 'lead-notes'].forEach((key) => client.invalidateQueries({ queryKey: [key] }));
      toast.success(leadId ? 'Lead updated.' : `Lead ${lead.lead_number} created.`);
      onSaved(lead);
    },
    onError: (error) => {
      const found = duplicatesFrom(error);
      if (found) {
        setDuplicates(found);
        return;
      }
      const fields = axios.isAxiosError<ApiErrorPayload>(error) ? error.response?.data?.errors : undefined;
      setErrors(Object.fromEntries(Object.entries(fields ?? {}).map(([key, messages]) => [key, messages[0]])));
      toast.error(fields ? 'Check the highlighted fields.' : getApiErrorMessage(error));
    },
  });
  return { save: mutation.mutate, isSaving: mutation.isPending, payload: mutation.variables, duplicates, clearDuplicates: () => setDuplicates(null), errors };
}
