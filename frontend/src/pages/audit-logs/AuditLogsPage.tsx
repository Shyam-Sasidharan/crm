import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Eye } from 'lucide-react';
import { auditLogsService } from '@/services/auditLogs.service';
import { useAuth } from '@/hooks/useAuth';
import { useDebounce } from '@/hooks/useDebounce';
import { PageHeader } from '@/components/common/PageHeader';
import { DataTable, type ColumnDef } from '@/components/common/DataTable';
import { SearchInput } from '@/components/forms/SearchInput';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import type { AuditLog } from '@/types';
import { formatAuditAction, formatDateTime } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/errors';

export default function AuditLogsPage() {
  const { timezone, paginationSize } = useAuth();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [selectedLog, setSelectedLog] = useState<AuditLog | null>(null);
  const debouncedSearch = useDebounce(search, 300);

  const query = useQuery({
    queryKey: ['audit-logs', { page, per_page: paginationSize, search: debouncedSearch, dateFrom, dateTo }],
    queryFn: () =>
      auditLogsService.list({
        page,
        per_page: paginationSize,
        search: debouncedSearch || undefined,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
      }),
  });

  const columns: ColumnDef<AuditLog>[] = [
    {
      key: 'created_at',
      header: 'Timestamp',
      render: (log) => (
        <span className="whitespace-nowrap text-xs text-muted-foreground">
          {formatDateTime(log.created_at, timezone)}
        </span>
      ),
    },
    {
      key: 'action',
      header: 'Action',
      render: (log) => (
        <Badge variant={log.action.includes('failed') ? 'danger' : log.action.includes('deleted') || log.action.includes('status') ? 'warning' : 'info'}>
          {formatAuditAction(log.action)}
        </Badge>
      ),
    },
    {
      key: 'user',
      header: 'Actor',
      render: (log) => (
        <div className="text-xs">
          <p className="font-medium text-foreground">{log.user?.name ?? 'System'}</p>
          <p className="text-muted-foreground">{log.user?.email ?? '—'}</p>
        </div>
      ),
    },
    {
      key: 'subject',
      header: 'Resource',
      render: (log) =>
        log.subject_type ? (
          <span className="font-mono text-xs text-muted-foreground">
            {log.subject_type} #{log.subject_id}
          </span>
        ) : (
          <span className="text-xs text-muted-foreground">—</span>
        ),
    },
    {
      key: 'ip_address',
      header: 'IP Address',
      render: (log) => (
        <span className="font-mono text-xs text-muted-foreground">{log.ip_address ?? '—'}</span>
      ),
    },
    {
      key: 'details',
      header: 'Details',
      headerClassName: 'text-right',
      className: 'text-right',
      render: (log) => (
        <Button variant="ghost" size="sm" onClick={() => setSelectedLog(log)} aria-label="View audit details">
          <Eye className="h-3.5 w-3.5" />
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-5">
      <PageHeader
        title="Audit Logs"
        description="Immutable security and administrative activity trail."
      />

      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search action or actor..."
        />
        <div className="flex flex-col gap-3 sm:flex-row">
          <Input
            type="date"
            aria-label="From date"
            value={dateFrom}
            onChange={(e) => {
              setDateFrom(e.target.value);
              setPage(1);
            }}
            className="w-full sm:w-40"
          />
          <Input
            type="date"
            aria-label="To date"
            value={dateTo}
            onChange={(e) => {
              setDateTo(e.target.value);
              setPage(1);
            }}
            className="w-full sm:w-40"
          />
        </div>
      </div>

      <DataTable
        columns={columns}
        data={query.data?.data ?? []}
        isLoading={query.isLoading}
        isError={query.isError}
        errorMessage={getApiErrorMessage(query.error)}
        onRetry={() => query.refetch()}
        meta={query.data?.meta}
        onPageChange={setPage}
        emptyTitle="No audit logs found"
      />

      <Dialog open={Boolean(selectedLog)} onOpenChange={(open) => !open && setSelectedLog(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{selectedLog ? formatAuditAction(selectedLog.action) : 'Audit Event'}</DialogTitle>
            <DialogDescription>
              {selectedLog ? `${formatDateTime(selectedLog.created_at, timezone)} · IP: ${selectedLog.ip_address ?? 'N/A'}` : ''}
            </DialogDescription>
          </DialogHeader>
          {selectedLog && (
            <div className="space-y-4 text-xs">
              <div className="grid grid-cols-1 gap-3 rounded-md border border-border bg-surface-muted/40 p-3 sm:grid-cols-2">
                <div>
                  <span className="text-muted-foreground">Actor: </span>
                  <span className="font-medium text-foreground">{selectedLog.user?.name ?? 'System'}</span>
                </div>
                <div>
                  <span className="text-muted-foreground">Action key: </span>
                  <span className="font-mono text-foreground">{selectedLog.action}</span>
                </div>
                <div className="sm:col-span-2">
                  <span className="text-muted-foreground">User agent: </span>
                  <span className="break-all text-foreground">{selectedLog.user_agent ?? '—'}</span>
                </div>
              </div>

              {selectedLog.old_values && (
                <div>
                  <p className="mb-1.5 font-semibold text-foreground">Previous values</p>
                  <pre className="max-h-48 overflow-auto rounded-md border border-border bg-surface-muted p-3 font-mono text-[11px]">
                    {JSON.stringify(selectedLog.old_values, null, 2)}
                  </pre>
                </div>
              )}

              {selectedLog.new_values && (
                <div>
                  <p className="mb-1.5 font-semibold text-foreground">Updated values</p>
                  <pre className="max-h-48 overflow-auto rounded-md border border-border bg-surface-muted p-3 font-mono text-[11px]">
                    {JSON.stringify(selectedLog.new_values, null, 2)}
                  </pre>
                </div>
              )}
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
