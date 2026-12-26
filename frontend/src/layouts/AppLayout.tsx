import * as React from 'react';
import {
  Building2,
  ChevronLeft,
  LogOut,
  Menu,
  Moon,
  Sun,
  UserCircle,
  X,
} from 'lucide-react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { toast } from 'sonner';
import { navigationSections } from '@/config/navigation';
import { useAuth } from '@/hooks/useAuth';
import { usePresence } from '@/hooks/usePresence';
import { useTheme } from '@/hooks/useTheme';
import { Avatar } from '@/components/ui/avatar';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Breadcrumbs, type BreadcrumbItem } from '@/components/common/Breadcrumbs';
import { cn } from '@/lib/utils';

const routeLabels: Record<string, string> = {
  '/': 'Dashboard',
  '/organizations': 'Organizations',
  '/users': 'User Management',
  '/roles': 'Roles & Permissions',
  '/audit-logs': 'Audit Logs',
  '/settings/email': 'Email / SMTP',
  '/settings': 'Organization Settings',
  '/profile': 'My Profile',
  '/leads': 'Leads',
  '/leads/dashboard': 'Lead Dashboard',
  '/leads/mine': 'My Leads',
  '/leads/unassigned': 'Unassigned Leads',
  '/leads/archived': 'Archived Leads',
  '/leads/new': 'Create Lead',
  '/leads/import': 'Import Leads',
  '/lead-configuration': 'Lead Configuration',
};

export function AppLayout() {
  const { user, settings, appName, hasPermission, logout } = useAuth();
  const { resolvedTheme, toggleTheme } = useTheme();
  const location = useLocation();
  const navigate = useNavigate();

  const [collapsed, setCollapsed] = React.useState(false);
  const [mobileOpen, setMobileOpen] = React.useState(false);
  const drawerMounted = usePresence(mobileOpen);

  React.useEffect(() => {
    // The mobile drawer is local UI state and must close whenever navigation changes.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setMobileOpen(false);
  }, [location.pathname]);

  const visibleSections = React.useMemo(
    () =>
      navigationSections
        .map((section) => ({
          ...section,
          items: section.items.filter((item) => (!item.superAdminOnly || user?.is_super_admin) && (!item.permission || hasPermission(item.permission))),
        }))
        .filter((section) => section.items.length > 0),
    [hasPermission, user?.is_super_admin],
  );

  const logoUrl = settings?.general?.logo_url ?? user?.organization?.logo_url ?? null;
  const orgName = settings?.general?.name ?? user?.organization?.name ?? appName;

  const breadcrumbs = React.useMemo<BreadcrumbItem[]>(() => {
    if (location.pathname === '/') return [{ label: 'Dashboard' }];
    const label = routeLabels[location.pathname] ?? (/^\/leads\/\d+/.test(location.pathname) ? 'Lead Details' : 'Page');
    return [{ label: 'Dashboard', to: '/' }, { label }];
  }, [location.pathname]);

  const handleLogout = async () => {
    await logout();
    toast.success('You have been signed out.');
    navigate('/login', { replace: true });
  };

  const renderNav = (isMobile = false) => (
    <nav aria-label="Main navigation" className="flex-1 space-y-5 overflow-y-auto px-3 py-4">
      {visibleSections.map((section, idx) => (
        <div key={section.title ?? `section-${idx}`} className="space-y-1">
          {section.title && (!collapsed || isMobile) && (
            <p className={cn('whitespace-nowrap px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground', !isMobile && 'animate-fade-in')}>
              {section.title}
            </p>
          )}
          {section.items.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.to === '/' || item.to === '/leads' || item.to === '/settings'}
                title={collapsed && !isMobile ? item.label : undefined}
                className={({ isActive }) =>
                  cn(
                    'group flex items-center gap-3 rounded-md px-2.5 py-2 text-sm font-medium transition-[color,background-color,padding]',
                    // Centres the icon in the narrow rail without making it jump while the width animates.
                    collapsed && !isMobile && 'pl-[13.5px] pr-0',
                    isActive
                      ? 'bg-primary-soft text-primary'
                      : 'text-muted-foreground hover:bg-surface-muted hover:text-foreground',
                  )
                }
              >
                <Icon className="h-4 w-4 shrink-0 transition-[scale] motion-safe:group-hover:scale-110" aria-hidden="true" />
                {(!collapsed || isMobile) && <span className={cn('truncate', !isMobile && 'animate-fade-in')}>{item.label}</span>}
              </NavLink>
            );
          })}
        </div>
      ))}
    </nav>
  );

  return (
    <div className="flex min-h-screen w-full overflow-x-hidden bg-background text-foreground">
      {/* Desktop Sidebar */}
      <aside
        className={cn(
          'hidden shrink-0 flex-col border-r border-border bg-surface transition-[width] duration-(--motion-base) lg:flex',
          collapsed ? 'w-[68px]' : 'w-64',
        )}
      >
        <div className="flex h-16 items-center justify-between border-b border-border px-3">
          <Link to="/" className="flex min-w-0 items-center gap-2.5 overflow-hidden">
            {logoUrl ? (
              <img
                src={logoUrl}
                alt={orgName}
                className="h-8 w-8 shrink-0 rounded-md border border-border object-cover"
              />
            ) : (
              <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                <Building2 className="h-4 w-4" aria-hidden="true" />
              </div>
            )}
            {!collapsed && (
              <span className="animate-fade-in truncate text-sm font-semibold tracking-tight text-foreground">
                {appName}
              </span>
            )}
          </Link>
        </div>

        {renderNav(false)}

        <div className="border-t border-border p-2">
          <button
            type="button"
            onClick={() => setCollapsed((c) => !c)}
            aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            className={cn(
              'flex w-full cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-xs font-medium text-muted-foreground transition-[color,background-color,padding] hover:bg-surface-muted hover:text-foreground',
              collapsed && 'pl-[17.5px] pr-0',
            )}
          >
            <ChevronLeft className={cn('h-4 w-4 shrink-0 transition-[rotate]', collapsed && 'rotate-180')} />
            {!collapsed && <span className="animate-fade-in whitespace-nowrap">Collapse sidebar</span>}
          </button>
        </div>
      </aside>

      {/* Mobile Drawer */}
      {drawerMounted && (
        <div className="fixed inset-0 z-50 flex lg:hidden" inert={!mobileOpen}>
          <button
            type="button"
            aria-label="Close navigation menu"
            className={cn('fixed inset-0 bg-slate-950/50', mobileOpen ? 'animate-fade-in' : 'animate-fade-out')}
            onClick={() => setMobileOpen(false)}
          />
          <aside
            className={cn(
              'relative z-10 flex h-full w-72 max-w-[85vw] flex-col border-r border-border bg-surface shadow-xl',
              mobileOpen ? 'animate-drawer-in' : 'animate-drawer-out',
            )}
          >
            <div className="flex h-16 items-center justify-between border-b border-border px-4">
              <div className="flex min-w-0 items-center gap-2.5">
                {logoUrl ? (
                  <img
                    src={logoUrl}
                    alt={orgName}
                    className="h-8 w-8 shrink-0 rounded-md border border-border object-cover"
                  />
                ) : (
                  <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                    <Building2 className="h-4 w-4" aria-hidden="true" />
                  </div>
                )}
                <span className="truncate text-sm font-semibold">{appName}</span>
              </div>
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                aria-label="Close navigation menu"
                className="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground"
              >
                <X className="h-5 w-5" />
              </button>
            </div>
            {renderNav(true)}
          </aside>
        </div>
      )}

      {/* Main Content */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-border bg-surface/95 px-4 backdrop-blur sm:px-6">
          <div className="flex min-w-0 items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              aria-label="Open navigation menu"
              className="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-md border border-border bg-surface text-foreground transition-colors hover:bg-surface-muted lg:hidden"
            >
              <Menu className="h-4 w-4" />
            </button>
            <div className="min-w-0">
              <Breadcrumbs items={breadcrumbs} />
              <p className="truncate text-xs text-muted-foreground sm:hidden">{orgName}</p>
            </div>
          </div>

          <div className="flex shrink-0 items-center gap-2">
            <span className="hidden rounded-full border border-border bg-surface-muted px-2.5 py-1 text-xs font-medium text-muted-foreground sm:inline-flex">
              {orgName}
            </span>

            <button
              type="button"
              onClick={toggleTheme}
              aria-label={resolvedTheme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-md border border-border bg-surface text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground"
            >
              {resolvedTheme === 'dark' ? <Sun className="h-4 w-4 animate-icon-in" /> : <Moon className="h-4 w-4 animate-icon-in" />}
            </button>

            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <button
                  type="button"
                  title="Open account menu"
                  className="flex cursor-pointer items-center gap-2 rounded-full border border-border bg-surface py-1 pl-1 pr-2.5 transition-colors hover:bg-surface-muted"
                >
                  <Avatar name={user?.name ?? 'User'} src={user?.avatar_url} size="sm" />
                  <span className="hidden max-w-[130px] truncate text-sm font-medium md:inline">
                    {user?.name}
                  </span>
                  <span className="sr-only">Account menu</span>
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel className="font-normal">
                  <div className="flex flex-col space-y-0.5">
                    <p className="truncate text-sm font-medium text-foreground">{user?.name}</p>
                    <p className="truncate text-xs text-muted-foreground">{user?.email}</p>
                    {user?.roles?.[0] && (
                      <p className="pt-0.5 text-[11px] font-medium text-primary">
                        {user.roles.map((r) => r.name).join(', ')}
                      </p>
                    )}
                  </div>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                {hasPermission('profile.view') && (
                  <DropdownMenuItem onSelect={() => navigate('/profile')}>
                    <UserCircle className="h-4 w-4 text-muted-foreground" />
                    My Profile
                  </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={handleLogout} className="text-danger focus:text-danger">
                  <LogOut className="h-4 w-4" />
                  Sign out
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>

        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
