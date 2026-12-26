import * as React from 'react';
import { useMatches } from 'react-router-dom';

/** Replays the page entrance when the route changes, but not when only the query string or an id does. */
export function PageTransition({ children }: { children: React.ReactNode }) {
  const matches = useMatches();
  return <div key={matches[matches.length - 1]?.id} className="animate-page-in">{children}</div>;
}
