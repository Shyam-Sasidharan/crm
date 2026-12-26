import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import * as useAuthModule from '@/hooks/useAuth';
import { organizationsService } from '@/services/organizations.service';
import { rolesService } from '@/services/roles.service';
import RolesPage from '@/pages/roles/RolesPage';
import type { Role } from '@/types';

vi.mock('@/services/roles.service', () => ({ rolesService: { list: vi.fn(), permissions: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn() } }));
vi.mock('@/services/organizations.service', () => ({ organizationsService: { list: vi.fn() } }));

const role = (id: number, name: string, extra: Partial<Role> = {}): Role => ({
  id, name, scope: 'organization', is_system: false, organization_id: 1, description: 'About', users_count: 0, permissions: ['leads.view'], locked_permissions: [], created_at: '', updated_at: '', ...extra,
});
const all = ['leads.view', 'organizations.view', 'organizations.create'];
const superRole = role(1, 'Super Admin', { is_system: true, scope: 'platform', organization_id: null, permissions: all, locked_permissions: all });
const adminRole = role(2, 'Organization Admin', { is_system: true, organization_id: null, permissions: ['leads.view', 'organizations.view'], locked_permissions: ['leads.view'] });

function open(user: object, permissions: string[] | 'all') {
  vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
    user, hasPermission: (name: string) => permissions === 'all' || permissions.includes(name),
  } as unknown as ReturnType<typeof useAuthModule.useAuth>);
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><RolesPage /></QueryClientProvider>);
}
const edit = async (index: number) => userEvent.click((await screen.findAllByRole('button', { name: 'Edit' }))[index]);

beforeEach(() => {
  // jsdom has no ResizeObserver, which the checkbox component needs.
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  vi.clearAllMocks();
  vi.mocked(rolesService.list).mockResolvedValue([superRole, adminRole, role(3, 'Own'), role(4, 'Shared', { organization_id: null })]);
  vi.mocked(rolesService.permissions).mockResolvedValue([
    { module: 'leads', label: 'Leads', description: '', permissions: [{ name: 'leads.view', description: 'See leads', platform_only: false }] },
    { module: 'organizations', label: 'Organizations', description: '', permissions: [
      { name: 'organizations.view', description: 'See organizations', platform_only: false },
      { name: 'organizations.create', description: 'Add organizations', platform_only: true },
    ] },
  ]);
  vi.mocked(rolesService.update).mockResolvedValue(superRole);
  vi.mocked(rolesService.create).mockResolvedValue(superRole);
  vi.mocked(organizationsService.list).mockResolvedValue({ data: [{ id: 1, name: 'Alpha' }, { id: 2, name: 'Beta' }] } as never);
});

describe('roles as Super Admin', () => {
  const user = { is_super_admin: true, organization_id: 1 };

  it('sends only the description when the Super Admin role is edited', async () => {
    open(user, 'all');
    await edit(0);
    expect(await screen.findByText(/always has every permission/i)).toBeVisible();
    expect(await screen.findByRole('checkbox', { name: /See leads/ })).toBeDisabled();
    await userEvent.clear(screen.getByLabelText('Description'));
    await userEvent.type(screen.getByLabelText('Description'), 'New words');
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(rolesService.update).toHaveBeenCalledWith(1, { description: 'New words' }));
  });

  it('sends nothing when nothing changed', async () => {
    open(user, 'all');
    await edit(1);
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(rolesService.update).not.toHaveBeenCalled();
  });

  it('locks essential and platform-only permissions and switches the rest', async () => {
    open(user, 'all');
    await edit(1);
    expect(await screen.findByRole('checkbox', { name: /See leads/ })).toBeDisabled();
    expect(screen.getByRole('checkbox', { name: /Add organizations/ })).toBeDisabled();
    await userEvent.click(screen.getByRole('checkbox', { name: 'Organizations' }));
    await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(rolesService.update).toHaveBeenCalledWith(2, { permissions: ['leads.view'] }));
  });

  it('creates a role in the chosen organization without platform-only permissions', async () => {
    open(user, 'all');
    await userEvent.click(await screen.findByRole('button', { name: 'Create Role' }));
    const dialog = within(screen.getByRole('dialog'));
    await userEvent.type(dialog.getByLabelText(/Role name/), 'Agent');
    await dialog.findByRole('option', { name: 'Beta' });
    await userEvent.selectOptions(dialog.getByLabelText('Organization'), 'Beta');
    await userEvent.click(await dialog.findByRole('checkbox', { name: 'Organizations' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Create role' }));
    await waitFor(() => expect(rolesService.create).toHaveBeenCalled());
    const sent = vi.mocked(rolesService.create).mock.calls[0][0];
    expect(sent.organization_id).toBe(2);
    expect(sent.permissions).toContain('organizations.view');
    expect(sent.permissions).not.toContain('organizations.create');
  });
});

describe('roles as an organization administrator', () => {
  it('only offers changes to roles of the own organization', async () => {
    open({ is_super_admin: false, organization_id: 1 }, 'all');
    expect(await screen.findAllByRole('button', { name: 'Edit' })).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: 'Delete' })).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: 'View permissions' })).toHaveLength(3);
    expect(organizationsService.list).not.toHaveBeenCalled();
  });

  it('offers no changes without the permission', async () => {
    open({ is_super_admin: false, organization_id: 1 }, ['roles.view']);
    expect(await screen.findAllByRole('button', { name: 'View permissions' })).toHaveLength(4);
    expect(screen.queryByRole('button', { name: /Edit|Delete|Create Role/ })).not.toBeInTheDocument();
  });
});
