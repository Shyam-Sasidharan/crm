import { act, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DialogPresence } from '@/components/ui/dialog-presence';
import { EXIT_MS, usePresence } from '@/hooks/usePresence';

function Form({ onClose }: { onClose: () => void }) {
  const [value, setValue] = useState('');
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogTitle>Form</DialogTitle>
        <DialogDescription>Example</DialogDescription>
        <input aria-label="Value" value={value} onChange={(event) => setValue(event.target.value)} />
      </DialogContent>
    </Dialog>
  );
}

function Host() {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}>Open</button>
      <DialogPresence>{open && <Form onClose={() => setOpen(false)} />}</DialogPresence>
    </>
  );
}

function Box({ present }: { present: boolean }) {
  return usePresence(present) ? <p>Box</p> : null;
}

describe('exit animations', () => {
  beforeEach(() => { vi.useFakeTimers(); });
  afterEach(() => { vi.useRealTimers(); });

  it('keeps an element for the length of the exit and then removes it', () => {
    const { rerender } = render(<Box present />);
    rerender(<Box present={false} />);
    expect(screen.getByText('Box')).toBeInTheDocument();
    act(() => { vi.advanceTimersByTime(EXIT_MS); });
    expect(screen.queryByText('Box')).not.toBeInTheDocument();
  });

  it('starts every opening with a fresh dialog, even during the previous exit', () => {
    render(<Host />);
    const open = screen.getByText('Open');
    fireEvent.click(open);
    fireEvent.change(screen.getByLabelText('Value'), { target: { value: 'typed' } });
    fireEvent.keyDown(screen.getByLabelText('Value'), { key: 'Escape' });
    fireEvent.click(open);
    expect(screen.getByLabelText('Value')).toHaveValue('');
  });
});
