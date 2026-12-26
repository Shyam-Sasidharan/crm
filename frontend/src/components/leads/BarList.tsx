/** Horizontal bars with the name and number written beside each one, so nothing depends on colour or hovering. */
export function BarList({ items, empty = 'No leads in this period.' }: { items: Array<{ name: string; total: number }>; empty?: string }) {
  const max = Math.max(1, ...items.map((item) => item.total));
  const sum = items.reduce((total, item) => total + item.total, 0);
  if (!items.length) return <p className="text-sm text-muted-foreground">{empty}</p>;
  return (
    <ul className="space-y-2.5 text-sm">
      {items.map((item) => (
        <li key={item.name} title={`${item.name}: ${item.total} (${Math.round((item.total / sum) * 100)}%)`}>
          <div className="flex justify-between gap-3">
            <span className="min-w-0 truncate">{item.name}</span>
            <span className="tabular-nums">{item.total}</span>
          </div>
          <div className="mt-1 h-2" aria-hidden="true">
            <div className="h-full min-w-[2px] origin-left animate-grow-x rounded-r bg-primary transition-[width] duration-(--motion-slow)" style={{ width: `${(item.total / max) * 100}%` }} />
          </div>
        </li>
      ))}
    </ul>
  );
}
