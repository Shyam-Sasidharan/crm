import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { Building2, Pencil, Plus, Power } from 'lucide-react';
import { toast } from 'sonner';
import { organizationsService } from '@/services/organizations.service';
import { useAuth } from '@/hooks/useAuth';
import { useDebounce } from '@/hooks/useDebounce';
import { PageHeader } from '@/components/common/PageHeader';
import { DataTable, type ColumnDef } from '@/components/common/DataTable';
import { StatusBadge } from '@/components/common/StatusBadge';
import { ConfirmDialog } from '@/components/common/ConfirmDialog';
import { SearchInput } from '@/components/forms/SearchInput';
import { FormField } from '@/components/forms/FormField';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import type { Organization } from '@/types';
import { formatDate } from '@/utils/format';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const orgSchema = z.object({
  name: z.string().trim().min(2, 'Organization name is required.').max(255),
  email: z.string().trim().email('Enter a valid email.').optional().or(z.literal('')),
  phone: z.string().trim().max(50).optional().or(z.literal('')),
  website: z.string().trim().url('Enter a valid URL (https://...).').optional().or(z.literal('')),
  city: z.string().trim().max(120).optional().or(z.literal('')),
  state: z.string().trim().max(120).optional().or(z.literal('')),
  country: z.string().trim().max(100).optional().or(z.literal('')),
  postal_code: z.string().trim().max(30).optional().or(z.literal('')),
  address: z.string().trim().max(500).optional().or(z.literal('')),
  timezone: z.string().trim().min(1),
  currency: z.string().trim().length(3, 'Use 3-letter currency code (e.g. INR).'),
});

type OrgFormValues = z.infer<typeof orgSchema>;

export default function OrganizationsPage() {
  const { user, timezone, paginationSize, hasPermission } = useAuth();
  const qc = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [sortBy, setSortBy] = useState('created_at');
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc');
  const debouncedSearch = useDebounce(search, 300);

  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingOrg, setEditingOrg] = useState<Organization | null>(null);
  const [statusTarget, setStatusTarget] = useState<Organization | null>(null);

  const query = useQuery({
    queryKey: ['organizations', { page, per_page: paginationSize, search: debouncedSearch, status: statusFilter, sortBy, sortDir }],
    queryFn: () =>
      organizationsService.list({
        page,
        per_page: paginationSize,
        search: debouncedSearch || undefined,
        status: statusFilter || undefined,
        sort_by: sortBy,
        sort_dir: sortDir,
      }),
  });

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<OrgFormValues>({
    resolver: zodResolver(orgSchema),
    defaultValues: {
      name: '',
      email: '',
      phone: '',
      website: '',
      city: '',
      state: 'Karnataka',
      country: 'IN',
      postal_code: '',
      address: '',
      timezone: 'Asia/Kolkata',
      currency: 'INR',
    },
  });

  const saveMutation = useMutation({
    mutationFn: async (values: OrgFormValues) => {
      const payload = {
        ...values,
        email: values.email || null,
        phone: values.phone || null,
        website: values.website || null,
        city: values.city || null,
        state: values.state || null,
        country: values.country || 'IN',
        postal_code: values.postal_code || null,
        address: values.address || null,
        currency: values.currency.toUpperCase(),
      };
      return editingOrg
        ? organizationsService.update(editingOrg.id, payload)
        : organizationsService.create(payload);
    },
    onSuccess: () => {
      toast.success(editingOrg ? 'Organization updated.' : 'Organization created.');
      qc.invalidateQueries({ queryKey: ['organizations'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setDialogOpen(false);
      setEditingOrg(null);
    },
    onError: (err) => {
      applyServerValidationErrors(err, setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const statusMutation = useMutation({
    mutationFn: (org: Organization) =>
      organizationsService.updateStatus(org.id, org.status === 'active' ? 'inactive' : 'active'),
    onSuccess: (updated) => {
      toast.success(`Organization marked as ${updated.status}.`);
      qc.invalidateQueries({ queryKey: ['organizations'] });
      qc.invalidateQueries({ queryKey: ['dashboard'] });
      setStatusTarget(null);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const openCreate = () => {
    setEditingOrg(null);
    reset({
      name: '',
      email: '',
      phone: '',
      website: '',
      city: '',
      state: 'Karnataka',
      country: 'IN',
      postal_code: '',
      address: '',
      timezone: 'Asia/Kolkata',
      currency: 'INR',
    });
    setDialogOpen(true);
  };

  const openEdit = (org: Organization) => {
    setEditingOrg(org);
    reset({
      name: org.name,
      email: org.email ?? '',
      phone: org.phone ?? '',
      website: org.website ?? '',
      city: org.city ?? '',
      state: org.state ?? '',
      country: org.country ?? 'IN',
      postal_code: org.postal_code ?? '',
      address: org.address ?? '',
      timezone: org.timezone,
      currency: org.currency,
    });
    setDialogOpen(true);
  };

  const handleSort = (key: string) => {
    if (sortBy === key) {
      setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortBy(key);
      setSortDir('asc');
    }
  };

  const columns: ColumnDef<Organization>[] = [
    {
      key: 'name',
      header: 'Organization',
      sortable: true,
      render: (org) => (
        <div className="flex items-center gap-3">
          {org.logo_url ? (
            <img
              src={org.logo_url}
              alt={org.name}
              className="h-9 w-9 shrink-0 rounded-md border border-border object-cover"
            />
          ) : (
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary-soft text-primary">
              <Building2 className="h-4 w-4" aria-hidden="true" />
            </div>
          )}
          <div className="min-w-0">
            <p className="truncate font-medium text-foreground">{org.name}</p>
            <p className="truncate text-xs text-muted-foreground">{org.slug}</p>
          </div>
        </div>
      ),
    },
    {
      key: 'contact',
      header: 'Contact',
      render: (org) => (
        <div className="text-xs">
          <p className="text-foreground">{org.email ?? '—'}</p>
          <p className="text-muted-foreground">{org.phone ?? '—'}</p>
        </div>
      ),
    },
    {
      key: 'region',
      header: 'Locale',
      render: (org) => (
        <div className="text-xs">
          <p className="text-foreground">{org.country} · {org.currency}</p>
          <p className="text-muted-foreground">{org.timezone}</p>
        </div>
      ),
    },
    {
      key: 'users_count',
      header: 'Users',
      render: (org) => <span className="font-medium">{org.users_count ?? 0}</span>,
    },
    {
      key: 'status',
      header: 'Status',
      sortable: true,
      render: (org) => <StatusBadge status={org.status} />,
    },
    {
      key: 'created_at',
      header: 'Created',
      sortable: true,
      render: (org) => (
        <span className="whitespace-nowrap text-xs text-muted-foreground">
          {formatDate(org.created_at, timezone)}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      headerClassName: 'text-right',
      className: 'text-right',
      render: (org) => (
        <div className="flex justify-end gap-1">
          {hasPermission('organizations.update') && (
            <Button variant="ghost" size="sm" onClick={() => openEdit(org)} aria-label={`Edit ${org.name}`}>
              <Pencil className="h-3.5 w-3.5" />
            </Button>
          )}
          {user?.is_super_admin && hasPermission('organizations.deactivate') && (
            <Button
              variant="ghost"
              size="sm"
              className={org.status === 'active' ? 'text-danger hover:text-danger' : 'text-success hover:text-success'}
              onClick={() => setStatusTarget(org)}
              aria-label={org.status === 'active' ? `Deactivate ${org.name}` : `Activate ${org.name}`}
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
        title="Organizations"
        description="Manage CRM organizations, regional settings, and workspace statuses."
        actions={
          user?.is_super_admin &&
          hasPermission('organizations.create') && (
            <Button onClick={openCreate}>
              <Plus className="h-4 w-4" />
              Add Organization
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
          placeholder="Search organizations..."
        />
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
            <option value="inactive">Inactive</option>
          </Select>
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
        sortBy={sortBy}
        sortDir={sortDir}
        onSort={handleSort}
        emptyTitle="No organizations found"
      />

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{editingOrg ? 'Edit Organization' : 'Create Organization'}</DialogTitle>
            <DialogDescription>
              {editingOrg
                ? 'Update organization profile and regional configuration.'
                : 'Provision a new isolated workspace organization.'}
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSubmit((v) => saveMutation.mutate(v))} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <FormField label="Organization name" htmlFor="org-name" error={errors.name?.message} required>
                <Input id="org-name" {...register('name')} />
              </FormField>
              <FormField label="Email" htmlFor="org-email" error={errors.email?.message}>
                <Input id="org-email" type="email" {...register('email')} />
              </FormField>
              <FormField label="Phone" htmlFor="org-phone" error={errors.phone?.message}>
                <Input id="org-phone" {...register('phone')} />
              </FormField>
              <FormField label="Website" htmlFor="org-website" error={errors.website?.message}>
                <Input id="org-website" placeholder="https://example.com" {...register('website')} />
              </FormField>
              <FormField label="Country" htmlFor="org-country" error={errors.country?.message}>
                <Input id="org-country" {...register('country')} />
              </FormField>
              <FormField label="State" htmlFor="org-state" error={errors.state?.message}>
                <Input id="org-state" {...register('state')} />
              </FormField>
              <FormField label="City" htmlFor="org-city" error={errors.city?.message}>
                <Input id="org-city" {...register('city')} />
              </FormField>
              <FormField label="Postal code" htmlFor="org-postal" error={errors.postal_code?.message}>
                <Input id="org-postal" {...register('postal_code')} />
              </FormField>
              <FormField label="Timezone" htmlFor="org-timezone" error={errors.timezone?.message} required>
                <Select id="org-timezone" {...register('timezone')}>
                  <option value="Asia/Kolkata">Asia/Kolkata (IST)</option>
                  <option value="UTC">UTC</option>
                  <option value="Asia/Dubai">Asia/Dubai</option>
                  <option value="Europe/London">Europe/London</option>
                  <option value="America/New_York">America/New_York</option>
                  <option value="America/Los_Angeles">America/Los_Angeles</option>
                </Select>
              </FormField>
              <FormField label="Currency (ISO 4217)" htmlFor="org-currency" error={errors.currency?.message} required>
                <Input id="org-currency" maxLength={3} placeholder="INR" {...register('currency')} />
              </FormField>
            </div>
            <FormField label="Address" htmlFor="org-address" error={errors.address?.message}>
              <Textarea id="org-address" rows={2} {...register('address')} />
            </FormField>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" isLoading={saveMutation.isPending}>
                {editingOrg ? 'Save changes' : 'Create organization'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={Boolean(statusTarget)}
        onOpenChange={(open) => !open && setStatusTarget(null)}
        title={statusTarget?.status === 'active' ? 'Deactivate organization?' : 'Activate organization?'}
        description={
          statusTarget?.status === 'active'
            ? `Deactivating "${statusTarget.name}" will immediately prevent its non-super-admin users from signing in.`
            : `Activating "${statusTarget?.name}" will restore workspace access for its active users.`
        }
        confirmLabel={statusTarget?.status === 'active' ? 'Deactivate' : 'Activate'}
        variant={statusTarget?.status === 'active' ? 'danger' : 'default'}
        isLoading={statusMutation.isPending}
        onConfirm={() => statusTarget && statusMutation.mutate(statusTarget)}
      />
    </div>
  );
}
