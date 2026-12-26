import { useQuery } from '@tanstack/react-query';
import {
  Activity,
  Building2,
  ClipboardList,
  Settings,
  ShieldCheck,
  UserCheck,
  UserPlus,
  Users,
  UserX,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { dashboardService } from '@/services/dashboard.service';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { LeadSummaryCard } from '@/components/leads/LeadSummaryCard';
import { StatusBadge } from '@/components/common/StatusBadge';
import { Avatar } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { formatAuditAction, formatDateTime } from '@/utils/format';

export default function DashboardPage() {
  const { user, timezone, hasPermission } = useAuth();

  const summaryQuery = useQuery({
    queryKey: ['dashboard', 'summary'],
    queryFn: dashboardService.summary,
  });

  const activityQuery = useQuery({
    queryKey: ['dashboard', 'recent-activity'],
    queryFn: dashboardService.recentActivity,
    enabled: hasPermission('audit_logs.view'),
  });

  if (summaryQuery.isError) {
    return (
      <>
        <PageHeader title="Dashboard" />
        <ErrorState onRetry={() => summaryQuery.refetch()} />
      </>
    );
  }

  const data = summaryQuery.data;
  const metrics = data?.metrics;

  const kpiCards = [
    {
      label: 'Total Users',
      value: metrics?.total_users,
      icon: Users,
      tone: 'text-primary bg-primary-soft',
      visible: true,
    },
    {
      label: 'Active Users',
      value: metrics?.active_users,
      icon: UserCheck,
      tone: 'text-success bg-success-soft',
      visible: true,
    },
    {
      label: 'Inactive Users',
      value: metrics?.inactive_users,
      icon: UserX,
      tone: 'text-danger bg-danger-soft',
      visible: true,
    },
    {
      label: 'Total Roles',
      value: metrics?.total_roles,
      icon: ShieldCheck,
      tone: 'text-info bg-info-soft',
      visible: true,
    },
  ];

  const quickActions = [
    {
      label: 'Manage Users',
      description: 'Invite, edit, or deactivate workspace accounts.',
      to: '/users',
      icon: UserPlus,
      visible: hasPermission('users.view'),
    },
    {
      label: 'Roles & Permissions',
      description: 'Configure access control policies and custom roles.',
      to: '/roles',
      icon: ShieldCheck,
      visible: hasPermission('roles.view'),
    },
    {
      label: 'Organization Settings',
      description: 'Update branding, regional defaults, and preferences.',
      to: '/settings',
      icon: Settings,
      visible: hasPermission('settings.view'),
    },
    {
      label: 'Organizations',
      description: 'Manage tenant organizations and workspace statuses.',
      to: '/organizations',
      icon: Building2,
      visible: hasPermission('organizations.view'),
    },
    {
      label: 'Audit Logs',
      description: 'Review immutable administrative security events.',
      to: '/audit-logs',
      icon: ClipboardList,
      visible: hasPermission('audit_logs.view'),
    },
  ].filter((a) => a.visible);

  return (
    <div className="space-y-6">
      <PageHeader
        title={`Welcome back, ${user?.name?.split(' ')[0] ?? 'User'}`}
        description={
          data?.organization
            ? `${data.organization.name} · ${data.organization.timezone} · ${data.organization.currency}`
            : 'Platform-wide administrative overview'
        }
        actions={
          hasPermission('users.create') && (
            <Button asChild size="sm">
              <Link to="/users">
                <UserPlus className="h-4 w-4" />
                Manage Users
              </Link>
            </Button>
          )
        }
      />

      {/* Core KPI Cards */}
      <div className="stagger grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {kpiCards.map((card) => {
          const Icon = card.icon;
          return (
            <Card key={card.label} className="transition-[border-color,box-shadow] hover:border-border-strong hover:shadow-sm">
              <CardContent className="flex items-center justify-between p-5">
                <div className="space-y-1">
                  <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    {card.label}
                  </p>
                  {summaryQuery.isLoading ? (
                    <Skeleton className="h-8 w-16" />
                  ) : (
                    <p className="animate-fade-in text-3xl font-semibold tracking-tight text-foreground">
                      {card.value ?? 0}
                    </p>
                  )}
                </div>
                <div className={`flex h-11 w-11 items-center justify-center rounded-lg ${card.tone}`}>
                  <Icon className="h-5 w-5" aria-hidden="true" />
                </div>
              </CardContent>
            </Card>
          );
        })}
      </div>

      {data?.lead_metrics && hasPermission('leads.view') && <LeadSummaryCard metrics={data.lead_metrics} />}

      {/* Super Admin Organization Stats */}
      {data?.organization_stats && (
        <Card className="animate-rise">
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <Building2 className="h-4 w-4 text-primary" aria-hidden="true" />
              Organization Overview
            </CardTitle>
            <CardDescription>Platform-wide organization statistics</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div className="rounded-md border border-border bg-surface-muted/40 p-4">
                <p className="text-xs text-muted-foreground">Total Organizations</p>
                <p className="mt-1 text-2xl font-semibold">{data.organization_stats.total}</p>
              </div>
              <div className="rounded-md border border-border bg-success-soft/50 p-4">
                <p className="text-xs text-success">Active Organizations</p>
                <p className="mt-1 text-2xl font-semibold text-success">
                  {data.organization_stats.active}
                </p>
              </div>
              <div className="rounded-md border border-border bg-danger-soft/50 p-4">
                <p className="text-xs text-danger">Inactive Organizations</p>
                <p className="mt-1 text-2xl font-semibold text-danger">
                  {data.organization_stats.inactive}
                </p>
              </div>
            </div>
          </CardContent>
        </Card>
      )}

      {/* Account Status Summary + Quick Actions */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader className="pb-3">
            <CardTitle>Recently Created Users</CardTitle>
            <CardDescription>Latest user accounts added to this scope</CardDescription>
          </CardHeader>
          <CardContent>
            {summaryQuery.isLoading ? (
              <div className="space-y-3">
                {Array.from({ length: 4 }).map((_, i) => (
                  <Skeleton key={i} className="h-12 w-full" />
                ))}
              </div>
            ) : data?.recent_users && data.recent_users.length > 0 ? (
              <div className="animate-fade-in divide-y divide-border">
                {data.recent_users.map((u) => (
                  <div key={u.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div className="flex min-w-0 items-center gap-3">
                      <Avatar name={u.name} src={u.avatar_url} size="md" />
                      <div className="min-w-0">
                        <p className="truncate text-sm font-medium text-foreground">{u.name}</p>
                        <p className="truncate text-xs text-muted-foreground">{u.email}</p>
                      </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      {u.roles?.[0] && <Badge variant="neutral">{u.roles[0].name}</Badge>}
                      <StatusBadge status={u.status} />
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <p className="py-6 text-center text-sm text-muted-foreground">
                No users found yet.
              </p>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-3">
            <CardTitle>Account Status Summary</CardTitle>
            <CardDescription>Breakdown of user account states</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex items-center justify-between rounded-md border border-border px-3 py-2.5 text-sm">
              <span className="text-muted-foreground">Active accounts</span>
              <Badge variant="success">{metrics?.active_users ?? 0}</Badge>
            </div>
            <div className="flex items-center justify-between rounded-md border border-border px-3 py-2.5 text-sm">
              <span className="text-muted-foreground">Pending activation</span>
              <Badge variant="warning">{metrics?.pending_users ?? 0}</Badge>
            </div>
            <div className="flex items-center justify-between rounded-md border border-border px-3 py-2.5 text-sm">
              <span className="text-muted-foreground">Inactive accounts</span>
              <Badge variant="danger">{metrics?.inactive_users ?? 0}</Badge>
            </div>
          </CardContent>
        </Card>
      </div>

      {/* Quick Actions */}
      {quickActions.length > 0 && (
        <Card>
          <CardHeader className="pb-3">
            <CardTitle>Quick Actions</CardTitle>
            <CardDescription>Administrative shortcuts based on your permissions</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {quickActions.map((action) => {
                const Icon = action.icon;
                return (
                  <Link
                    key={action.to}
                    to={action.to}
                    className="group flex items-start gap-3 rounded-md border border-border bg-surface p-3.5 transition-[background-color,border-color,box-shadow,translate] hover:border-primary/40 hover:shadow-sm motion-safe:hover:-translate-y-0.5 hover:bg-primary-soft/30"
                  >
                    <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-surface-muted text-muted-foreground transition-colors group-hover:bg-primary-soft group-hover:text-primary">
                      <Icon className="h-4 w-4" aria-hidden="true" />
                    </div>
                    <div className="min-w-0">
                      <p className="text-sm font-medium text-foreground">{action.label}</p>
                      <p className="mt-0.5 text-xs text-muted-foreground">{action.description}</p>
                    </div>
                  </Link>
                );
              })}
            </div>
          </CardContent>
        </Card>
      )}

      {/* Recent Administrative Activity */}
      {hasPermission('audit_logs.view') && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between pb-3">
            <div>
              <CardTitle className="flex items-center gap-2">
                <Activity className="h-4 w-4 text-primary" aria-hidden="true" />
                Recent Administrative Activity
              </CardTitle>
              <CardDescription>Latest recorded security and administrative events</CardDescription>
            </div>
            <Button asChild variant="outline" size="sm">
              <Link to="/audit-logs">View all</Link>
            </Button>
          </CardHeader>
          <CardContent>
            {activityQuery.isLoading ? (
              <div className="space-y-2.5">
                {Array.from({ length: 4 }).map((_, i) => (
                  <Skeleton key={i} className="h-10 w-full" />
                ))}
              </div>
            ) : activityQuery.data && activityQuery.data.length > 0 ? (
              <div className="animate-fade-in divide-y divide-border">
                {activityQuery.data.map((log) => (
                  <div
                    key={log.id}
                    className="flex flex-col gap-1 py-2.5 sm:flex-row sm:items-center sm:justify-between"
                  >
                    <div className="min-w-0 text-sm">
                      <span className="font-medium text-foreground">
                        {formatAuditAction(log.action)}
                      </span>
                      <span className="text-muted-foreground">
                        {' '}
                        · {log.user?.name ?? 'System'}
                      </span>
                    </div>
                    <span className="shrink-0 text-xs text-muted-foreground">
                      {formatDateTime(log.created_at, timezone)}
                    </span>
                  </div>
                ))}
              </div>
            ) : (
              <p className="py-6 text-center text-sm text-muted-foreground">
                No administrative activity recorded yet.
              </p>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
