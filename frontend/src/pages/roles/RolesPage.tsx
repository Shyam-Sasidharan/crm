import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Lock, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import { rolesService, type RoleInput } from '@/services/roles.service';
import { organizationsService } from '@/services/organizations.service';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { ConfirmDialog } from '@/components/common/ConfirmDialog';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import type { PermissionItem, Role } from '@/types';
import { getApiErrorMessage } from '@/utils/errors';

const SUPER_ADMIN_ROLE = 'Super Admin';
const isSuperAdminRole = (role: Role | null) => Boolean(role?.is_system && role.name === SUPER_ADMIN_ROLE);
const sameSet = (a: string[], b: string[]) => a.length === b.length && a.every((item) => b.includes(item));

export default function RolesPage() {
  const { user, hasPermission } = useAuth();
  const isSuperAdmin = Boolean(user?.is_super_admin);
  const canAssignPermissions = hasPermission('permissions.assign');
  const qc = useQueryClient();

  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingRole, setEditingRole] = useState<Role | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Role | null>(null);

  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [organizationId, setOrganizationId] = useState('');
  const [selectedPermissions, setSelectedPermissions] = useState<string[]>([]);
  const [formError, setFormError] = useState<string | null>(null);

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    queryFn: rolesService.list,
  });

  const permissionsQuery = useQuery({
    queryKey: ['permissions'],
    queryFn: rolesService.permissions,
    enabled: hasPermission('permissions.view') || hasPermission('roles.view'),
  });

  const orgsQuery = useQuery({
    queryKey: ['organizations', 'select'],
    queryFn: () => organizationsService.list({ per_page: 100 }),
    enabled: isSuperAdmin,
  });

  const saveMutation = useMutation({
    mutationFn: () => {
      const nextName = name.trim();
      const nextDescription = description.trim() || null;
      if (!editingRole) {
        return rolesService.create({
          name: nextName,
          description: nextDescription,
          permissions: canAssignPermissions ? selectedPermissions : [],
          ...(isSuperAdmin ? { organization_id: organizationId ? Number(organizationId) : null } : {}),
        });
      }
      // Send only what changed: resending untouched permissions trips the protection on administrator roles.
      const changes: Partial<RoleInput> = {};
      if (!editingRole.is_system && nextName !== editingRole.name) changes.name = nextName;
      if (nextDescription !== (editingRole.description ?? null)) changes.description = nextDescription;
      if (!sameSet(selectedPermissions, editingRole.permissions ?? [])) changes.permissions = selectedPermissions;
      return Object.keys(changes).length > 0 ? rolesService.update(editingRole.id, changes) : Promise.resolve(editingRole);
    },
    onSuccess: () => {
      toast.success(editingRole ? 'Role updated successfully.' : 'Role created successfully.');
      qc.invalidateQueries({ queryKey: ['roles'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setDialogOpen(false);
      setEditingRole(null);
    },
    onError: (err) => {
      setFormError(getApiErrorMessage(err));
      toast.error(getApiErrorMessage(err));
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (role: Role) => rolesService.remove(role.id),
    onSuccess: () => {
      toast.success('Role deleted successfully.');
      qc.invalidateQueries({ queryKey: ['roles'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setDeleteTarget(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const openCreate = () => {
    setEditingRole(null);
    setName('');
    setDescription('');
    setOrganizationId(user?.organization_id ? String(user.organization_id) : '');
    setSelectedPermissions(['dashboard.view', 'profile.view', 'profile.update', 'profile.change_password']);
    setFormError(null);
    setDialogOpen(true);
  };

  const openEdit = (role: Role) => {
    setEditingRole(role);
    setName(role.name);
    setDescription(role.description ?? '');
    setSelectedPermissions(role.permissions ?? []);
    setFormError(null);
    setDialogOpen(true);
  };

  const togglePermission = (perm: string) => {
    setSelectedPermissions((prev) =>
      prev.includes(perm) ? prev.filter((p) => p !== perm) : [...prev, perm],
    );
  };

  /** Why a permission cannot be switched for the role in the dialog, or null when it can. */
  const lockReason = (perm: PermissionItem): string | null => {
    if (isSuperAdminRole(editingRole)) return null; // Explained once, above the list.
    if (editingRole?.locked_permissions?.includes(perm.name)) return 'Always on for this role';
    if (perm.platform_only) return 'Super Admin only';
    return null;
  };

  const toggleGroup = (groupPerms: string[], allSelected: boolean) => {
    if (allSelected) {
      setSelectedPermissions((prev) => prev.filter((p) => !groupPerms.includes(p)));
    } else {
      setSelectedPermissions((prev) => Array.from(new Set([...prev, ...groupPerms])));
    }
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingRole?.is_system && name.trim().length < 2) {
      setFormError('Role name must be at least 2 characters.');
      return;
    }
    setFormError(null);
    saveMutation.mutate();
  };

  const canEditRole = (role: Role) => {
    if (isSuperAdmin) return true;
    return !role.is_system && role.organization_id === user?.organization_id && hasPermission('roles.update');
  };

  const canDeleteRole = (role: Role) => {
    if (role.is_system) return false;
    return hasPermission('roles.delete') && (isSuperAdmin || role.organization_id === user?.organization_id);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Roles & Permissions"
        description="Configure role-based access control and manage module permission assignments."
        actions={
          hasPermission('roles.create') && (
            <Button onClick={openCreate}>
              <Plus className="h-4 w-4" />
              Create Role
            </Button>
          )
        }
      />

      {rolesQuery.isError ? (
        <ErrorState message={getApiErrorMessage(rolesQuery.error)} onRetry={() => rolesQuery.refetch()} />
      ) : rolesQuery.isLoading ? (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 6 }).map((_, i) => (
            <Skeleton key={i} className="h-44 w-full" />
          ))}
        </div>
      ) : (
        <div className="stagger grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {(rolesQuery.data ?? []).map((role) => (
            <Card key={role.id} className="flex flex-col justify-between transition-[border-color,box-shadow] hover:border-border-strong hover:shadow-sm">
              <CardHeader className="pb-3">
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2 min-w-0">
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary-soft text-primary">
                      {role.is_system ? (
                        <Lock className="h-4 w-4" aria-hidden="true" />
                      ) : (
                        <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                      )}
                    </div>
                    <CardTitle className="truncate text-base">{role.name}</CardTitle>
                  </div>
                  <div className="flex shrink-0 items-center gap-1">
                    {role.is_system && <Badge variant="neutral">System</Badge>}
                    {role.scope === 'platform' && <Badge variant="info">Platform</Badge>}
                  </div>
                </div>
                <CardDescription className="pt-1">
                  {role.description ?? 'Custom workspace role.'}
                </CardDescription>
                {isSuperAdmin && !role.is_system && (
                  <p className="text-xs text-muted-foreground">{role.organization?.name ?? 'All organizations'}</p>
                )}
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="flex items-center justify-between text-xs text-muted-foreground">
                  <span>{role.permissions?.length ?? 0} permissions</span>
                  <span>{role.users_count ?? 0} users assigned</span>
                </div>
                <div className="flex flex-wrap gap-2 border-t border-border pt-3">
                  {canEditRole(role) ? (
                    <Button variant="outline" size="sm" onClick={() => openEdit(role)}>
                      <Pencil className="h-3.5 w-3.5" />
                      Edit
                    </Button>
                  ) : (
                    <Button variant="ghost" size="sm" onClick={() => openEdit(role)}>
                      View permissions
                    </Button>
                  )}
                  {canDeleteRole(role) && (
                    <Button
                      variant="danger-outline"
                      size="sm"
                      disabled={(role.users_count ?? 0) > 0}
                      title={(role.users_count ?? 0) > 0 ? 'Unassign all users before deleting this role' : 'Delete role'}
                      onClick={() => setDeleteTarget(role)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                      Delete
                    </Button>
                  )}
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="max-w-3xl">
          <DialogHeader>
            <DialogTitle>
              {editingRole ? `${canEditRole(editingRole) ? 'Edit' : 'View'} Role: ${editingRole.name}` : 'Create Custom Role'}
            </DialogTitle>
            <DialogDescription>
              Select individual permissions or toggle entire modules.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmit} className="space-y-5">
            {formError && (
              <div role="alert" className="rounded-md border border-danger/30 bg-danger-soft px-3 py-2 text-sm text-danger">
                {formError}
              </div>
            )}

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <FormField label="Role name" htmlFor="role-name" required>
                <Input
                  id="role-name"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  disabled={Boolean(editingRole?.is_system) || Boolean(editingRole && !canEditRole(editingRole))}
                />
              </FormField>
              <FormField label="Description" htmlFor="role-desc">
                <Textarea
                  id="role-desc"
                  rows={1}
                  className="min-h-[36px]"
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  disabled={Boolean(editingRole && !canEditRole(editingRole))}
                />
              </FormField>
            </div>

            {!editingRole && isSuperAdmin && (
              <FormField label="Organization" htmlFor="role-org">
                <Select id="role-org" value={organizationId} onChange={(e) => setOrganizationId(e.target.value)}>
                  <option value="">All organizations</option>
                  {(orgsQuery.data?.data ?? []).map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name}
                    </option>
                  ))}
                </Select>
              </FormField>
            )}

            <div className="space-y-3">
              <h4 className="text-sm font-semibold text-foreground">Permissions</h4>
              {isSuperAdminRole(editingRole) ? (
                <p className="text-sm text-muted-foreground">
                  Super Admin always has every permission, including those of new modules. You can edit the description only.
                </p>
              ) : (
                isSuperAdmin && editingRole && editingRole.organization_id === null && (
                  <p className="text-sm text-muted-foreground">
                    This role is shared. Changes apply to its users in every organization.
                  </p>
                )
              )}
              {permissionsQuery.isLoading ? (
                <Skeleton className="h-40 w-full" />
              ) : (
                <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                  {(permissionsQuery.data ?? []).map((group) => {
                    const readOnly =
                      !canAssignPermissions || isSuperAdminRole(editingRole) || Boolean(editingRole && !canEditRole(editingRole));
                    const groupNames = group.permissions.map((p) => p.name);
                    // Only these follow the module checkbox. Locked and platform-only permissions keep their value.
                    const switchable = group.permissions.filter((p) => !lockReason(p)).map((p) => p.name);
                    const allChecked = (switchable.length > 0 ? switchable : groupNames).every((p) => selectedPermissions.includes(p));
                    const someChecked = groupNames.some((p) => selectedPermissions.includes(p));

                    return (
                      <div key={group.module} className="rounded-md border border-border bg-surface-muted/30 p-3.5">
                        <div className="mb-2.5 flex items-center justify-between gap-2 border-b border-border pb-2">
                          <label className="flex cursor-pointer items-center gap-2 text-sm font-semibold text-foreground">
                            <Checkbox
                              checked={allChecked ? true : someChecked ? 'indeterminate' : false}
                              disabled={readOnly || switchable.length === 0}
                              onCheckedChange={() => toggleGroup(switchable, allChecked)}
                            />
                            {group.label}
                          </label>
                          <span className="text-[11px] text-muted-foreground">
                            {groupNames.filter((p) => selectedPermissions.includes(p)).length}/{groupNames.length}
                          </span>
                        </div>
                        <div className="space-y-2">
                          {group.permissions.map((perm) => (
                            <label
                              key={perm.name}
                              className="flex cursor-pointer items-start gap-2 text-xs"
                            >
                              <Checkbox
                                className="mt-0.5"
                                checked={selectedPermissions.includes(perm.name)}
                                disabled={readOnly || lockReason(perm) !== null}
                                onCheckedChange={() => togglePermission(perm.name)}
                              />
                              <span className="leading-snug">
                                <span className="font-medium text-foreground">{perm.description}</span>
                                <span className="block font-mono text-[10px] text-muted-foreground">
                                  {perm.name}
                                </span>
                                {lockReason(perm) && (
                                  <span className="block text-[11px] text-muted-foreground">{lockReason(perm)}</span>
                                )}
                              </span>
                            </label>
                          ))}
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Close
              </Button>
              {(!editingRole || canEditRole(editingRole)) && (
                <Button type="submit" isLoading={saveMutation.isPending}>
                  {editingRole ? 'Save changes' : 'Create role'}
                </Button>
              )}
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onOpenChange={(open) => !open && setDeleteTarget(null)}
        title="Delete custom role?"
        description={`Are you sure you want to delete "${deleteTarget?.name}"? This action cannot be undone.`}
        confirmLabel="Delete role"
        isLoading={deleteMutation.isPending}
        onConfirm={() => deleteTarget && deleteMutation.mutate(deleteTarget)}
      />
    </div>
  );
}
