import { lazy, Suspense } from 'react';
import { createBrowserRouter } from 'react-router-dom';
import { AppLayout } from '@/layouts/AppLayout';
import { AuthLayout } from '@/layouts/AuthLayout';
import { GuestRoute, PermissionRoute, ProtectedRoute, SuperAdminRoute } from '@/routes/ProtectedRoute';
import { PageTransition } from '@/components/common/PageTransition';
import { Skeleton } from '@/components/ui/skeleton';

const LoginPage = lazy(() => import('@/pages/auth/LoginPage'));
const ForgotPasswordPage = lazy(() => import('@/pages/auth/ForgotPasswordPage'));
const ResetPasswordPage = lazy(() => import('@/pages/auth/ResetPasswordPage'));
const AcceptInvitationPage = lazy(() => import('@/pages/auth/AcceptInvitationPage'));

const VerifyEmailPage = lazy(() => import('@/pages/auth/VerifyEmailPage'));

const DashboardPage = lazy(() => import('@/pages/dashboard/DashboardPage'));
const OrganizationsPage = lazy(() => import('@/pages/organizations/OrganizationsPage'));
const UsersPage = lazy(() => import('@/pages/users/UsersPage'));
const RolesPage = lazy(() => import('@/pages/roles/RolesPage'));
const AuditLogsPage = lazy(() => import('@/pages/audit-logs/AuditLogsPage'));
const SettingsPage = lazy(() => import('@/pages/settings/SettingsPage'));
const EmailSettingsPage = lazy(() => import('@/pages/settings/EmailSettingsPage'));
const ProfilePage = lazy(() => import('@/pages/profile/ProfilePage'));
const LeadsPage = lazy(() => import('@/pages/leads/LeadsAdvancedPage'));
const LeadDetailsActionsPage = lazy(() => import('@/pages/leads/LeadDetailsActionsPage'));
const LeadConfigurationPage = lazy(() => import('@/pages/leads/LeadConfigurationAdvancedPage'));
const LeadDashboardPage = lazy(() => import('@/pages/leads/LeadDashboardPage'));
const LeadFormPage = lazy(() => import('@/pages/leads/LeadFormPage'));
const LeadImportPage = lazy(() => import('@/pages/leads/LeadImportMappingPage'));

const AccessDeniedPage = lazy(() => import('@/pages/errors/AccessDeniedPage'));
const NotFoundPage = lazy(() => import('@/pages/errors/NotFoundPage'));

function PageLoader() {
  return (
    <div className="animate-fade-in space-y-4">
      <Skeleton className="h-8 w-48" />
      <Skeleton className="h-44 w-full" />
    </div>
  );
}

const withSuspense = (element: React.ReactNode) => (
  <Suspense fallback={<PageLoader />}><PageTransition>{element}</PageTransition></Suspense>
);

export const router = createBrowserRouter([
  {
    element: <GuestRoute />,
    children: [
      {
        element: <AuthLayout />,
        children: [
          { path: '/login', element: withSuspense(<LoginPage />) },
          { path: '/forgot-password', element: withSuspense(<ForgotPasswordPage />) },
          { path: '/reset-password', element: withSuspense(<ResetPasswordPage />) },
          { path: '/accept-invitation', element: withSuspense(<AcceptInvitationPage />) },
        ],
      },
    ],
  },
  // Open to everyone: the person may or may not be signed in when they follow the emailed link.
  {
    element: <AuthLayout />,
    children: [{ path: '/verify-email', element: withSuspense(<VerifyEmailPage />) }],
  },
  {
    element: <ProtectedRoute />,
    children: [
      {
        element: <AppLayout />,
        children: [
          {
            path: '/',
            element: withSuspense(
              <PermissionRoute permission="dashboard.view">
                <DashboardPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/organizations',
            element: withSuspense(
              <PermissionRoute permission="organizations.view">
                <OrganizationsPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/users',
            element: withSuspense(
              <PermissionRoute permission="users.view">
                <UsersPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/roles',
            element: withSuspense(
              <PermissionRoute permission="roles.view">
                <RolesPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/audit-logs',
            element: withSuspense(
              <PermissionRoute permission="audit_logs.view">
                <AuditLogsPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/settings',
            element: withSuspense(
              <PermissionRoute permission="settings.view">
                <SettingsPage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/settings/email',
            element: withSuspense(<SuperAdminRoute><EmailSettingsPage /></SuperAdminRoute>),
          },
          {
            path: '/profile',
            element: withSuspense(
              <PermissionRoute permission="profile.view">
                <ProfilePage />
              </PermissionRoute>,
            ),
          },
          {
            path: '/leads',
            element: withSuspense(<PermissionRoute permission="leads.view"><LeadsPage key="all" /></PermissionRoute>),
          },
          {
            path: '/leads/dashboard',
            element: withSuspense(<PermissionRoute permission="leads.view"><LeadDashboardPage /></PermissionRoute>),
          },
          {
            path: '/leads/new',
            element: withSuspense(<PermissionRoute permission="leads.create"><LeadFormPage key="new" /></PermissionRoute>),
          },
          {
            path: '/leads/import',
            element: withSuspense(<PermissionRoute permission="leads.import"><LeadImportPage /></PermissionRoute>),
          },
          {
            path: '/leads/mine',
            element: withSuspense(<PermissionRoute permission="leads.view"><LeadsPage key="mine" view="mine" /></PermissionRoute>),
          },
          {
            path: '/leads/unassigned',
            element: withSuspense(<PermissionRoute permission="leads.view_all"><LeadsPage key="unassigned" view="unassigned" /></PermissionRoute>),
          },
          {
            path: '/leads/archived',
            element: withSuspense(<PermissionRoute permission="leads.archive"><LeadsPage key="archived" view="archived" /></PermissionRoute>),
          },
          {
            path: '/leads/:id/edit',
            element: withSuspense(<PermissionRoute permission="leads.update"><LeadFormPage key="edit" /></PermissionRoute>),
          },
          {
            path: '/leads/:id',
            element: withSuspense(<PermissionRoute permission="leads.view"><LeadDetailsActionsPage /></PermissionRoute>),
          },
          {
            path: '/lead-configuration',
            element: withSuspense(<PermissionRoute permission="leads.configuration"><LeadConfigurationPage /></PermissionRoute>),
          },
          { path: '/403', element: withSuspense(<AccessDeniedPage />) },
          { path: '*', element: withSuspense(<NotFoundPage />) },
        ],
      },
    ],
  },
]);
