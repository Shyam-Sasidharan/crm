import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { PermissionRoute, ProtectedRoute } from '@/routes/ProtectedRoute';
import { PermissionGuard } from '@/components/common/PermissionGuard';
import * as useAuthModule from '@/hooks/useAuth';

describe('ProtectedRoute & PermissionGuard', () => {
  it('redirects unauthenticated users to /login', () => {
    vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
      isAuthenticated: false,
      isLoading: false,
      hasPermission: () => false,
      hasAnyPermission: () => false,
    } as unknown as ReturnType<typeof useAuthModule.useAuth>);

    render(
      <MemoryRouter initialEntries={['/users']}>
        <Routes>
          <Route element={<ProtectedRoute />}>
            <Route path="/users" element={<div>Users Secret Page</div>} />
          </Route>
          <Route path="/login" element={<div>Login Page</div>} />
        </Routes>
      </MemoryRouter>,
    );

    expect(screen.getByText('Login Page')).toBeInTheDocument();
  });

  it('redirects unauthorized users to /403', () => {
    vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
      isAuthenticated: true,
      isLoading: false,
      hasPermission: (p: string) => p === 'dashboard.view',
      hasAnyPermission: (ps: string[]) => ps.includes('dashboard.view'),
    } as unknown as ReturnType<typeof useAuthModule.useAuth>);

    render(
      <MemoryRouter initialEntries={['/users']}>
        <Routes>
          <Route
            path="/users"
            element={
              <PermissionRoute permission="users.view">
                <div>Users Secret Page</div>
              </PermissionRoute>
            }
          />
          <Route path="/403" element={<div>Access Denied</div>} />
        </Routes>
      </MemoryRouter>,
    );

    expect(screen.getByText('Access Denied')).toBeInTheDocument();
  });

  it('renders PermissionGuard children only when permitted', () => {
    vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
      hasPermission: (p: string) => p === 'users.view',
      hasAnyPermission: (ps: string[]) => ps.includes('users.view'),
    } as unknown as ReturnType<typeof useAuthModule.useAuth>);

    render(
      <div>
        <PermissionGuard permission="users.view">
          <span>Visible Action</span>
        </PermissionGuard>
        <PermissionGuard permission="roles.delete">
          <span>Hidden Action</span>
        </PermissionGuard>
      </div>,
    );

    expect(screen.getByText('Visible Action')).toBeInTheDocument();
    expect(screen.queryByText('Hidden Action')).not.toBeInTheDocument();
  });
});
