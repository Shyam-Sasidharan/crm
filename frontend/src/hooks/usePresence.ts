import { useEffect, useState } from 'react';

/** Slightly longer than --motion-fast in index.css, so an exit animation always finishes before its element is removed. */
export const EXIT_MS = 160;

/** Stays true for a moment after `present` turns false, which leaves time for an exit animation. */
export function usePresence(present: boolean): boolean {
  const [mounted, setMounted] = useState(present);
  if (present && !mounted) setMounted(true);
  useEffect(() => {
    if (present || !mounted) return;
    const timer = setTimeout(() => setMounted(false), EXIT_MS);
    return () => clearTimeout(timer);
  }, [present, mounted]);
  return present || mounted;
}
