import * as React from 'react';
import { DialogClosingContext } from '@/components/ui/dialog';
import { usePresence } from '@/hooks/usePresence';

/**
 * Lets a dialog that is rendered conditionally fade out instead of vanishing:
 * <DialogPresence>{adding && <QuickAddLeadDialog ... />}</DialogPresence>
 * Each opening is a new instance, so a form never keeps values from the previous one.
 */
export function DialogPresence({ children }: { children: React.ReactNode }) {
  const present = Boolean(children);
  const mounted = usePresence(present);
  const [held, setHeld] = React.useState({ children, present, id: 0 });
  if (present ? held.children !== children : held.present) {
    setHeld({ children: present ? children : held.children, present, id: present && !held.present ? held.id + 1 : held.id });
  }
  if (!mounted) return null;
  return (
    <DialogClosingContext.Provider value={!present}>
      <React.Fragment key={held.id}>{held.children}</React.Fragment>
    </DialogClosingContext.Provider>
  );
}
