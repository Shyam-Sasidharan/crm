import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { DataTable, type ColumnDef } from '@/components/common/DataTable';
import { StatusBadge } from '@/components/common/StatusBadge';
import { formatDateTime } from '@/utils/format';

interface Row {
  id: number;
  name: string;
  status: string;
}

const columns: ColumnDef<Row>[] = [
  { key: 'name', header: 'Name', render: (r) => r.name },
  { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} /> },
];

describe('DataTable & Utilities', () => {
  it('renders empty state when data is empty', () => {
    render(<DataTable columns={columns} data={[]} emptyTitle="Nothing here" />);
    expect(screen.getByText('Nothing here')).toBeInTheDocument();
  });

  it('renders error state and triggers retry', async () => {
    const onRetry = vi.fn();
    render(
      <DataTable
        columns={columns}
        data={[]}
        isError
        errorMessage="Server unreachable"
        onRetry={onRetry}
      />,
    );
    expect(screen.getByRole('alert')).toHaveTextContent('Server unreachable');
    await userEvent.click(screen.getByRole('button', { name: /try again/i }));
    expect(onRetry).toHaveBeenCalledTimes(1);
  });

  it('renders rows and pagination controls', async () => {
    const onPageChange = vi.fn();
    render(
      <DataTable
        columns={columns}
        data={[{ id: 1, name: 'Acme Corp', status: 'active' }]}
        meta={{ current_page: 1, per_page: 20, total: 25, last_page: 2 }}
        onPageChange={onPageChange}
      />,
    );
    expect(screen.getByText('Acme Corp')).toBeInTheDocument();
    expect(screen.getByText('Active')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: /next page/i }));
    expect(onPageChange).toHaveBeenCalledWith(2);
  });

  it('formats timestamps gracefully', () => {
    expect(formatDateTime(null)).toBe('Never');
    expect(formatDateTime('2026-12-24T05:00:00Z', 'Asia/Kolkata')).toContain('2026');
  });
});
