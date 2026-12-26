import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';

type Props = Omit<React.ComponentProps<typeof Input>, 'value' | 'onChange'> & { value: string; onCommit: (value: string) => void };

/** Reports a value once typing pauses, so each keystroke does not start a request. */
export function DebouncedInput({ value, onCommit, ...props }: Props) {
  const [text, setText] = useState(value);
  const [seen, setSeen] = useState(value);
  const commit = useRef(onCommit);
  if (value !== seen) {
    setSeen(value);
    if (value !== text.trim()) setText(value);
  }
  useEffect(() => {
    commit.current = onCommit;
  });
  useEffect(() => {
    if (text.trim() === value) return;
    const timer = setTimeout(() => commit.current(text.trim()), 350);
    return () => clearTimeout(timer);
  }, [text, value]);
  return <Input {...props} value={text} onChange={(event) => setText(event.target.value)} />;
}
