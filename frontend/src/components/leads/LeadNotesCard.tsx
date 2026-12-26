import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type LeadNote } from '@/services/leads.service';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { getApiErrorMessage } from '@/utils/errors';
import { formatDateTime } from '@/utils/format';

export function LeadNotesCard({ leadId, canAdd }: { leadId: number; canAdd: boolean }) {
  const { timezone } = useAuth();
  const client = useQueryClient();
  const [text, setText] = useState('');
  const [editing, setEditing] = useState<LeadNote | null>(null);
  const notes = useQuery({ queryKey: ['lead-notes', leadId], queryFn: () => leadsService.notes(leadId) });
  const options = (message: string, done: () => void) => ({
    onSuccess: () => {
      done();
      toast.success(message);
      client.invalidateQueries({ queryKey: ['lead-notes', leadId] });
      client.invalidateQueries({ queryKey: ['lead-history', leadId] });
    },
    onError: (error: unknown) => { toast.error(getApiErrorMessage(error)); },
  });
  const add = useMutation({ mutationFn: () => leadsService.addNote(leadId, text.trim()), ...options('Note added.', () => setText('')) });
  const save = useMutation({ mutationFn: (note: LeadNote) => leadsService.updateNote(leadId, note.id, note.content.trim()), ...options('Note updated.', () => setEditing(null)) });
  return (
    <Card>
      <CardHeader><CardTitle>Notes</CardTitle></CardHeader>
      <CardContent className="space-y-3 text-sm">
        {canAdd && (
          <>
            <Textarea aria-label="New note" placeholder="Add an internal note" maxLength={10000} value={text} onChange={(event) => setText(event.target.value)} />
            <Button size="sm" disabled={!text.trim()} isLoading={add.isPending} onClick={() => add.mutate()}>Add note</Button>
          </>
        )}
        {notes.isError && <p role="alert" className="text-danger">Notes could not be loaded. <button type="button" className="underline" onClick={() => notes.refetch()}>Try again</button></p>}
        {notes.data?.length === 0 && <p className="text-muted-foreground">No notes yet.</p>}
        <ul className="space-y-2">
          {notes.data?.map((note) => (
            <li key={note.id} className="rounded-md border border-border p-3">
              {editing?.id === note.id ? (
                <div className="space-y-2">
                  <Textarea aria-label="Edit note" maxLength={10000} value={editing.content} onChange={(event) => setEditing({ ...editing, content: event.target.value })} />
                  <div className="flex gap-2">
                    <Button size="sm" disabled={!editing.content.trim()} isLoading={save.isPending} onClick={() => save.mutate(editing)}>Save note</Button>
                    <Button size="sm" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                  </div>
                </div>
              ) : (
                <>
                  <p className="whitespace-pre-wrap break-words">{note.content}</p>
                  <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    <span>{note.user?.name ?? 'Former user'} · {formatDateTime(note.created_at, timezone)}{note.edited && ` · edited ${formatDateTime(note.updated_at, timezone)}`}</span>
                    {canAdd && note.can_edit && <Button size="sm" variant="ghost" onClick={() => setEditing(note)}>Edit note</Button>}
                  </p>
                </>
              )}
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}
