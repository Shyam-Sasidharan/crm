import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { Ban, Mail, MailCheck, Pencil, Plus, Power } from 'lucide-react';
import { toast } from 'sonner';
import { usersService, type EmailedUser } from '@/services/users.service';
import { EmailStatus } from '@/components/users/EmailStatus';
import { rolesService } from '@/services/roles.service';
import { organizationsService } from '@/services/organizations.service';
import { useAuth } from '@/hooks/useAuth';
import { useDebounce } from '@/hooks/useDebounce';
import { PageHeader } from '@/components/common/PageHeader';
import { DataTable, type ColumnDef } from '@/components/common/DataTable';
import { StatusBadge } from '@/components/common/StatusBadge';
import { ConfirmDialog } from '@/components/common/ConfirmDialog';
import { SearchInput } from '@/components/forms/SearchInput';
import { FormField } from '@/components/forms/FormField';
import { Avatar } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import type { User } from '@/types';
import { formatDate, formatDateTime } from '@/utils/format';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const createUserSchema = z
  .object({
    name: z.string().trim().min(2, 'Full name is required.').max(255),
    email: z.string().trim().email('Enter a valid email address.'),
    phone: z.string().trim().max(50).optional().or(z.literal('')),
    role: z.string().min(1, 'Select a role.'),
    organization_id: z.string().optional(),
    send_invitation: z.boolean(),
    password: z.string().optional(),
    password_confirmation: z.string().optional(),
  })
  .superRefine((val, ctx) => {
    if (!val.send_invitation) {
      if (!val.password || val.password.length < 12) {
        ctx.addIssue({
          code: z.ZodIssueCode.custom,
          message: 'Password must be at least 12 characters.',
          path: ['password'],
        });
      }
      if (val.password !== val.password_confirmation) {
        ctx.addIssue({
          code: z.ZodIssueCode.custom,
          message: 'Passwords do not match.',
          path: ['password_confirmation'],
        });
      }
    }
  });

const editUserSchema = z.object({
  name: z.string().trim().min(2, 'Full name is required.').max(255),
  email: z.string().trim().email('Enter a valid email address.'),
  phone: z.string().trim().max(50).optional().or(z.literal('')),
  role: z.string().min(1, 'Select a role.'),
  status: z.enum(['active', 'inactive', 'pending']),
});

type CreateValues = z.infer<typeof createUserSchema>;
type EditValues = z.infer<typeof editUserSchema>;

export default function UsersPage() {
  const { user: currentUser, timezone, paginationSize, hasPermission } = useAuth();
  const qc = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [sortBy, setSortBy] = useState('created_at');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');
  const debouncedSearch = useDebounce(search, 300);

  const [createOpen, setCreateOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<User | null>(null);
  const [statusTarget, setStatusTarget] = useState<User | null>(null);
  const [revokeTarget, setRevokeTarget] = useState<User | null>(null);

  const usersQuery = useQuery({
    queryKey: ['users', { page, per_page: paginationSize, search: debouncedSearch, role: roleFilter, status: statusFilter, sortBy, sortDir }],
    queryFn: () =>
      usersService.list({
        page,
        per_page: paginationSize,
        search: debouncedSearch || undefined,
        role: roleFilter || undefined,
        status: statusFilter || undefined,
        sort_by: sortBy,
        sort_dir: sortDir,
      }),
  });

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    queryFn: rolesService.list,
    enabled: hasPermission('roles.view') || hasPermission('users.assign_roles'),
  });

  const orgsQuery = useQuery({
    queryKey: ['organizations', 'select'],
    queryFn: () => organizationsService.list({ per_page: 100 }),
    enabled: Boolean(currentUser?.is_super_admin),
  });

  const createForm = useForm<CreateValues>({
    resolver: zodResolver(createUserSchema),
    defaultValues: {
      name: '',
      email: '',
      phone: '',
      role: 'Viewer',
      organization_id: '',
      send_invitation: true,
      password: '',
      password_confirmation: '',
    },
  });

  const editForm = useForm<EditValues>({
    resolver: zodResolver(editUserSchema),
  });

  const sendInvitation = createForm.watch('send_invitation');

  const announce = ({ message, delivered }: EmailedUser) =>
    delivered ? toast.success(message) : toast.warning(message, { duration: 12_000 });

  const createMutation = useMutation({
    mutationFn: (values: CreateValues) =>
      usersService.create({
        name: values.name,
        email: values.email,
        phone: values.phone || null,
        roles: [values.role],
        organization_id: values.organization_id ? Number(values.organization_id) : undefined,
        send_invitation: values.send_invitation,
        ...(values.send_invitation
          ? {}
          : { password: values.password, password_confirmation: values.password_confirmation }),
      }),
    onSuccess: (result) => {
      announce(result);
      qc.invalidateQueries({ queryKey: ['users'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setCreateOpen(false);
      createForm.reset();
    },
    onError: (err) => {
      applyServerValidationErrors(err, createForm.setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const updateMutation = useMutation({
    mutationFn: ({ id, values }: { id: number; values: EditValues }) =>
      usersService.update(id, {
        name: values.name,
        email: values.email,
        phone: values.phone || null,
        status: values.status,
        // Sent only when changed, so saving a phone number never rewrites someone's roles.
        ...(hasPermission('users.assign_roles') && values.role !== editingUser?.roles?.[0]?.name ? { roles: [values.role] } : {}),
      }),
    onSuccess: (result) => {
      announce(result);
      qc.invalidateQueries({ queryKey: ['users'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setEditingUser(null);
    },
    onError: (err) => {
      applyServerValidationErrors(err, editForm.setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const statusMutation = useMutation({
    mutationFn: (target: User) =>
      usersService.updateStatus(target.id, target.status === 'active' ? 'inactive' : 'active'),
    onSuccess: (updated) => {
      toast.success(`User account marked as ${updated.status}.`);
      qc.invalidateQueries({ queryKey: ['users'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setStatusTarget(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const resendMutation = useMutation({
    mutationFn: (id: number) => usersService.resendInvitation(id),
    onSuccess: announce,
    onError: (err) => toast.error(getApiErrorMessage(err)),
    onSettled: () => qc.invalidateQueries({ queryKey: ['users'] }),
  });

  const verifyMutation = useMutation({
    mutationFn: (id: number) => usersService.resendVerification(id),
    onSuccess: announce,
    onError: (err) => toast.error(getApiErrorMessage(err)),
    onSettled: () => qc.invalidateQueries({ queryKey: ['users'] }),
  });

  const revokeMutation = useMutation({
    mutationFn: (id: number) => usersService.revokeInvitation(id),
    onSuccess: (message) => {
      toast.success(message);
      setRevokeTarget(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
    onSettled: () => qc.invalidateQueries({ queryKey: ['users'] }),
  });

  // A Super Admin receives the roles of every organization, but a user can only hold shared roles
  // and those of their own organization.
  const rolesFor = (organizationId: number | null) =>
    (rolesQuery.data ?? []).filter(
      (r) =>
        (currentUser?.is_super_admin || r.scope !== 'platform') &&
        (r.organization_id === null || r.organization_id === organizationId),
    );
  const selectedOrganization = createForm.watch('organization_id');
  const createRoles = rolesFor(selectedOrganization ? Number(selectedOrganization) : (currentUser?.organization_id ?? null));
  const editRoles = rolesFor(editingUser?.organization_id ?? null);

  const openEdit = (target: User) => {
    setEditingUser(target);
    editForm.reset({
      name: target.name,
      email: target.email,
      phone: target.phone ?? '',
      role: target.roles?.[0]?.name ?? 'Viewer',
      status: target.status,
    });
  };

  const handleSort = (key: string) => {
    if (sortBy === key) {
      setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortBy(key);
      setSortDir('asc');
    }
  };

  const columns: ColumnDef<User>[] = [
    {
      key: 'name',
      header: 'User',
      sortable: true,
      render: (u) => (
        <div className="flex items-center gap-3">
          <Avatar name={u.name} src={u.avatar_url} size="md" />
          <div className="min-w-0">
            <p className="truncate font-medium text-foreground">{u.name}</p>
            <p className="truncate text-xs text-muted-foreground">{u.email}</p>
          </div>
        </div>
      ),
    },
    ...(currentUser?.is_super_admin
      ? [
          {
            key: 'organization',
            header: 'Organization',
            render: (u: User) => (
              <span className="text-xs text-muted-foreground">{u.organization?.name ?? 'Platform'}</span>
            ),
          },
        ]
      : []),
    {
      key: 'phone',
      header: 'Phone',
      render: (u) => <span className="whitespace-nowrap text-xs text-muted-foreground">{u.phone ?? '—'}</span>,
    },
    {
      key: 'role',
      header: 'Role',
      render: (u) => (
        <div className="flex flex-wrap gap-1">
          {u.roles?.length ? (
            u.roles.map((r) => (
              <Badge key={r.id} variant={r.scope === 'platform' ? 'info' : 'default'}>
                {r.name}
              </Badge>
            ))
          ) : (
            <span className="text-xs text-muted-foreground">None</span>
          )}
        </div>
      ),
    },
    {
      key: 'status',
      header: 'Account',
      sortable: true,
      render: (u) => <StatusBadge status={u.status} />,
    },
    {
      key: 'email_status',
      header: 'Email',
      render: (u) => <EmailStatus user={u} timezone={timezone} />,
    },
    {
      key: 'last_login_at',
      header: 'Last Login',
      sortable: true,
      render: (u) => (
        <span className="whitespace-nowrap text-xs text-muted-foreground">
          {formatDateTime(u.last_login_at, timezone)}
        </span>
      ),
    },
    {
      key: 'created_at',
      header: 'Created',
      sortable: true,
      render: (u) => (
        <span className="whitespace-nowrap text-xs text-muted-foreground">
          {formatDate(u.created_at, timezone)}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      headerClassName: 'text-right',
      className: 'text-right',
      render: (u) => (
        <div className="flex justify-end gap-1">
          {u.invitation_status && hasPermission('users.update') && (u.status === 'pending' || hasPermission('users.deactivate')) && (
            <Button
              variant="ghost"
              size="sm"
              disabled={resendMutation.isPending}
              onClick={() => resendMutation.mutate(u.id)}
              title="Resend invitation"
              aria-label={`Resend invitation to ${u.name}`}
            >
              <Mail className="h-3.5 w-3.5" />
            </Button>
          )}
          {(u.invitation_status === 'sent' || u.invitation_status === 'expired') && hasPermission('users.update') && (
            <Button
              variant="ghost"
              size="sm"
              className="text-danger hover:text-danger"
              onClick={() => setRevokeTarget(u)}
              title="Revoke invitation"
              aria-label={`Revoke invitation of ${u.name}`}
            >
              <Ban className="h-3.5 w-3.5" />
            </Button>
          )}
          {u.status === 'active' && !u.email_verified_at && hasPermission('users.update') && (
            <Button
              variant="ghost"
              size="sm"
              disabled={verifyMutation.isPending}
              onClick={() => verifyMutation.mutate(u.id)}
              title="Send verification email"
              aria-label={`Send verification email to ${u.name}`}
            >
              <MailCheck className="h-3.5 w-3.5" />
            </Button>
          )}
          {hasPermission('users.update') && (
            <Button variant="ghost" size="sm" onClick={() => openEdit(u)} aria-label={`Edit ${u.name}`}>
              <Pencil className="h-3.5 w-3.5" />
            </Button>
          )}
          {hasPermission('users.deactivate') && u.id !== currentUser?.id && (u.status === 'active' || !u.invitation_status) && (
            <Button
              variant="ghost"
              size="sm"
              className={u.status === 'active' ? 'text-danger hover:text-danger' : 'text-success hover:text-success'}
              onClick={() => setStatusTarget(u)}
              aria-label={u.status === 'active' ? `Deactivate ${u.name}` : `Activate ${u.name}`}
            >
              <Power className="h-3.5 w-3.5" />
            </Button>
          )}
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-5">
      <PageHeader
        title="User Management"
        description="Invite team members, manage roles, and control account access."
        actions={
          hasPermission('users.create') && (
            <Button onClick={() => setCreateOpen(true)}>
              <Plus className="h-4 w-4" />
              Add User
            </Button>
          )
        }
      />

      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <SearchInput
          value={search}
          onChange={(v) => {
            setSearch(v);
            setPage(1);
          }}
          placeholder="Search name, email, or phone..."
        />
        <div className="flex flex-col gap-3 sm:flex-row">
          <div className="w-full sm:w-44">
            <Select
              aria-label="Filter by role"
              value={roleFilter}
              onChange={(e) => {
                setRoleFilter(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All roles</option>
              {Array.from(new Set((rolesQuery.data ?? []).map((r) => r.name))).map((name) => (
                <option key={name} value={name}>
                  {name}
                </option>
              ))}
            </Select>
          </div>
          <div className="w-full sm:w-44">
            <Select
              aria-label="Filter by status"
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All statuses</option>
              <option value="active">Active</option>
              <option value="pending">Pending</option>
              <option value="inactive">Inactive</option>
            </Select>
          </div>
        </div>
      </div>

      <DataTable
        columns={columns}
        data={usersQuery.data?.data ?? []}
        isLoading={usersQuery.isLoading}
        isError={usersQuery.isError}
        errorMessage={getApiErrorMessage(usersQuery.error)}
        onRetry={() => usersQuery.refetch()}
        meta={usersQuery.data?.meta}
        onPageChange={setPage}
        sortBy={sortBy}
        sortDir={sortDir}
        onSort={handleSort}
        emptyTitle="No users found"
      />

      {/* Create / Invite User Dialog */}
      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Add New User</DialogTitle>
            <DialogDescription>
              Create a user account and optionally send an activation invitation email.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={createForm.handleSubmit((v) => createMutation.mutate(v))} className="space-y-4">
            <FormField label="Full name" htmlFor="u-name" error={createForm.formState.errors.name?.message} required>
              <Input id="u-name" {...createForm.register('name')} />
            </FormField>
            <FormField label="Email address" htmlFor="u-email" error={createForm.formState.errors.email?.message} required>
              <Input id="u-email" type="email" {...createForm.register('email')} />
            </FormField>
            <FormField label="Phone number" htmlFor="u-phone" error={createForm.formState.errors.phone?.message}>
              <Input id="u-phone" placeholder="+91 98765 43210" {...createForm.register('phone')} />
            </FormField>

            {currentUser?.is_super_admin && (
              <FormField label="Organization" htmlFor="u-org">
                <Select
                  id="u-org"
                  {...createForm.register('organization_id', {
                    // The chosen role may belong to the previous organization.
                    onChange: () => createForm.setValue('role', 'Viewer'),
                  })}
                >
                  <option value="">Platform / Default</option>
                  {(orgsQuery.data?.data ?? []).map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name}
                    </option>
                  ))}
                </Select>
              </FormField>
            )}

            <FormField label="Role" htmlFor="u-role" error={createForm.formState.errors.role?.message} required>
              <Select id="u-role" {...createForm.register('role')}>
                {createRoles.map((r) => (
                  <option key={r.id} value={r.name}>
                    {r.name}
                  </option>
                ))}
              </Select>
            </FormField>

            <label className="flex cursor-pointer items-center gap-2 rounded-md border border-border bg-surface-muted/40 p-3 text-sm">
              <input
                type="checkbox"
                className="h-4 w-4 rounded accent-primary"
                {...createForm.register('send_invitation')}
              />
              <span>
                Send an invitation by email
                <span className="block text-xs text-muted-foreground">
                  {sendInvitation
                    ? 'The account stays pending until the person opens the link and chooses a password.'
                    : 'The account is active at once with your password. The person gets a welcome email to confirm the address.'}
                </span>
              </span>
            </label>

            {!sendInvitation && (
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <FormField
                  label="Initial password"
                  htmlFor="u-password"
                  error={createForm.formState.errors.password?.message}
                  required
                >
                  <Input id="u-password" type="password" {...createForm.register('password')} />
                </FormField>
                <FormField
                  label="Confirm password"
                  htmlFor="u-password-confirm"
                  error={createForm.formState.errors.password_confirmation?.message}
                  required
                >
                  <Input id="u-password-confirm" type="password" {...createForm.register('password_confirmation')} />
                </FormField>
              </div>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" isLoading={createMutation.isPending}>
                {sendInvitation ? 'Send Invitation' : 'Create User'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Edit User Dialog */}
      <Dialog open={Boolean(editingUser)} onOpenChange={(open) => !open && setEditingUser(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Edit User</DialogTitle>
            <DialogDescription>Update profile information, role assignment, and account status.</DialogDescription>
          </DialogHeader>
          <form
            onSubmit={editForm.handleSubmit(
              (values) => editingUser && updateMutation.mutate({ id: editingUser.id, values }),
            )}
            className="space-y-4"
          >
            <FormField label="Full name" htmlFor="eu-name" error={editForm.formState.errors.name?.message} required>
              <Input id="eu-name" {...editForm.register('name')} />
            </FormField>
            <FormField label="Email address" htmlFor="eu-email" error={editForm.formState.errors.email?.message} required>
              <Input id="eu-email" type="email" {...editForm.register('email')} />
            </FormField>
            <FormField label="Phone number" htmlFor="eu-phone" error={editForm.formState.errors.phone?.message}>
              <Input id="eu-phone" {...editForm.register('phone')} />
            </FormField>
            {hasPermission('users.assign_roles') && (
              <FormField label="Role" htmlFor="eu-role" error={editForm.formState.errors.role?.message} required>
                <Select id="eu-role" {...editForm.register('role')}>
                  {editRoles.map((r) => (
                    <option key={r.id} value={r.name}>
                      {r.name}
                    </option>
                  ))}
                </Select>
              </FormField>
            )}
            <FormField
              label="Account status"
              htmlFor="eu-status"
              hint={editingUser?.invitation_status ? 'Becomes active when the person accepts the invitation.' : undefined}
            >
              <Select id="eu-status" {...editForm.register('status')}>
                {editingUser?.status === 'pending' && <option value="pending">Pending</option>}
                {!editingUser?.invitation_status && <option value="active">Active</option>}
                <option value="inactive">Inactive</option>
              </Select>
            </FormField>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setEditingUser(null)}>
                Cancel
              </Button>
              <Button type="submit" isLoading={updateMutation.isPending}>
                Save changes
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={Boolean(revokeTarget)}
        onOpenChange={(open) => !open && setRevokeTarget(null)}
        title="Revoke invitation?"
        description={`The link sent to ${revokeTarget?.email} will stop working. The account stays pending, and you can invite "${revokeTarget?.name}" again later.`}
        confirmLabel="Revoke invitation"
        isLoading={revokeMutation.isPending}
        onConfirm={() => revokeTarget && revokeMutation.mutate(revokeTarget.id)}
      />

      {/* Deactivate / Activate Confirmation */}
      <ConfirmDialog
        open={Boolean(statusTarget)}
        onOpenChange={(open) => !open && setStatusTarget(null)}
        title={statusTarget?.status === 'active' ? 'Deactivate user account?' : 'Reactivate user account?'}
        description={
          statusTarget?.status === 'active'
            ? `"${statusTarget.name}" will lose access immediately and cannot sign in until reactivated. Historical audit records are preserved.`
            : `"${statusTarget?.name}" will regain access to the workspace.`
        }
        confirmLabel={statusTarget?.status === 'active' ? 'Deactivate user' : 'Activate user'}
        variant={statusTarget?.status === 'active' ? 'danger' : 'default'}
        isLoading={statusMutation.isPending}
        onConfirm={() => statusTarget && statusMutation.mutate(statusTarget)}
      />
    </div>
  );
}
