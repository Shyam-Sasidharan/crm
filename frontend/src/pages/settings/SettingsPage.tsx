import { useEffect, useRef } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { Building2, Trash2, Upload } from 'lucide-react';
import { toast } from 'sonner';
import { settingsService } from '@/services/settings.service';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { FormField } from '@/components/forms/FormField';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const settingsSchema = z.object({
  general: z.object({
    name: z.string().trim().min(2, 'Organization name is required.'),
    email: z.string().trim().email('Enter a valid email.').optional().or(z.literal('')),
    phone: z.string().trim().max(50).optional().or(z.literal('')),
    website: z.string().trim().url('Enter a valid URL.').optional().or(z.literal('')),
    address: z.string().trim().max(500).optional().or(z.literal('')),
    city: z.string().trim().max(120).optional().or(z.literal('')),
    state: z.string().trim().max(120).optional().or(z.literal('')),
    country: z.string().trim().max(100).optional().or(z.literal('')),
    postal_code: z.string().trim().max(30).optional().or(z.literal('')),
  }),
  regional: z.object({
    country: z.string().trim().min(1, 'Country is required.'),
    state: z.string().trim().max(120).optional().or(z.literal('')),
    timezone: z.string().trim().min(1, 'Timezone is required.'),
    currency: z.string().trim().length(3, 'Use 3-letter ISO currency code.'),
    date_format: z.enum(['d/m/Y', 'm/d/Y', 'Y-m-d', 'd-M-Y']),
    time_format: z.enum(['h:i A', 'H:i']),
    financial_year_start_month: z.coerce.number().int().min(1).max(12),
  }),
  preferences: z.object({
    default_pagination_size: z.coerce.number().int(),
    app_display_name: z.string().trim().min(2, 'Display name is required.').max(120),
    theme: z.enum(['light', 'dark', 'system']),
  }),
});

type SettingsValues = z.infer<typeof settingsSchema>;

const months = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

export default function SettingsPage() {
  const { hasPermission, updateSettingsCache } = useAuth();
  const qc = useQueryClient();
  const fileRef = useRef<HTMLInputElement>(null);
  const canEdit = hasPermission('settings.update');

  const query = useQuery({
    queryKey: ['settings'],
    queryFn: settingsService.get,
  });

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<z.input<typeof settingsSchema>, unknown, SettingsValues>({
    resolver: zodResolver(settingsSchema),
  });

  useEffect(() => {
    if (query.data) {
      reset({
        general: {
          name: query.data.general.name ?? '',
          email: query.data.general.email ?? '',
          phone: query.data.general.phone ?? '',
          website: query.data.general.website ?? '',
          address: query.data.general.address ?? '',
          city: query.data.general.city ?? '',
          state: query.data.general.state ?? '',
          country: query.data.general.country ?? 'IN',
          postal_code: query.data.general.postal_code ?? '',
        },
        regional: {
          country: query.data.regional.country ?? 'IN',
          state: query.data.regional.state ?? '',
          timezone: query.data.regional.timezone ?? 'Asia/Kolkata',
          currency: query.data.regional.currency ?? 'INR',
          date_format: (query.data.regional.date_format as SettingsValues['regional']['date_format']) ?? 'd/m/Y',
          time_format: (query.data.regional.time_format as SettingsValues['regional']['time_format']) ?? 'h:i A',
          financial_year_start_month: query.data.regional.financial_year_start_month ?? 4,
        },
        preferences: {
          default_pagination_size: query.data.preferences.default_pagination_size ?? 20,
          app_display_name: query.data.preferences.app_display_name ?? 'Enterprise CRM',
          theme: query.data.preferences.theme ?? 'light',
        },
      });
    }
  }, [query.data, reset]);

  const saveMutation = useMutation({
    mutationFn: (values: SettingsValues) =>
      settingsService.update({
        general: {
          ...values.general,
          email: values.general.email || null,
          phone: values.general.phone || null,
          website: values.general.website || null,
          address: values.general.address || null,
          city: values.general.city || null,
          state: values.general.state || null,
          country: values.general.country || 'IN',
          postal_code: values.general.postal_code || null,
        },
        regional: {
          ...values.regional,
          state: values.regional.state || null,
          currency: values.regional.currency.toUpperCase(),
        },
        preferences: values.preferences,
      }),
    onSuccess: (updated) => {
      toast.success('Organization settings saved.');
      updateSettingsCache(updated);
      qc.setQueryData(['settings'], updated);
      qc.invalidateQueries({ queryKey: ['dashboard'] });
    },
    onError: (err) => {
      applyServerValidationErrors(err, setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const uploadLogoMutation = useMutation({
    mutationFn: (file: File) => settingsService.uploadLogo(file),
    onSuccess: (updated) => {
      toast.success('Organization logo updated.');
      updateSettingsCache(updated);
      qc.setQueryData(['settings'], updated);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const deleteLogoMutation = useMutation({
    mutationFn: settingsService.deleteLogo,
    onSuccess: (updated) => {
      toast.success('Organization logo removed.');
      updateSettingsCache(updated);
      qc.setQueryData(['settings'], updated);
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  if (query.isError) {
    return (
      <>
        <PageHeader title="Organization Settings" />
        <ErrorState message={getApiErrorMessage(query.error)} onRetry={() => query.refetch()} />
      </>
    );
  }

  if (query.isLoading) {
    return (
      <div className="space-y-5">
        <PageHeader title="Organization Settings" />
        <Skeleton className="h-96 w-full" />
      </div>
    );
  }

  const logoUrl = query.data?.general?.logo_url;

  return (
    <div className="space-y-5">
      <PageHeader
        title="Organization Settings"
        description="Configure your organization profile, regional formatting, and application preferences."
      />

      <form onSubmit={handleSubmit((v) => saveMutation.mutate(v))}>
        <Tabs defaultValue="general" className="space-y-4">
          <TabsList>
            <TabsTrigger value="general">General</TabsTrigger>
            <TabsTrigger value="regional">Regional</TabsTrigger>
            <TabsTrigger value="preferences">Preferences</TabsTrigger>
          </TabsList>

          <TabsContent value="general">
            <Card>
              <CardHeader>
                <CardTitle>General Information</CardTitle>
                <CardDescription>Organization identity, logo, and business contact details.</CardDescription>
              </CardHeader>
              <CardContent className="space-y-5">
                <div className="flex flex-col gap-4 rounded-md border border-border bg-surface-muted/30 p-4 sm:flex-row sm:items-center">
                  {logoUrl ? (
                    <img
                      src={logoUrl}
                      alt="Organization logo"
                      className="h-16 w-16 rounded-lg border border-border object-cover"
                    />
                  ) : (
                    <div className="flex h-16 w-16 items-center justify-center rounded-lg bg-primary-soft text-primary">
                      <Building2 className="h-7 w-7" aria-hidden="true" />
                    </div>
                  )}
                  <div className="space-y-2">
                    <p className="text-sm font-medium">Organization logo</p>
                    <p className="text-xs text-muted-foreground">JPG, PNG, or WEBP. Maximum 2 MB.</p>
                    {canEdit && (
                      <div className="flex flex-wrap gap-2">
                        <input
                          ref={fileRef}
                          type="file"
                          accept="image/png,image/jpeg,image/webp"
                          className="hidden"
                          onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (file) uploadLogoMutation.mutate(file);
                            e.target.value = '';
                          }}
                        />
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          isLoading={uploadLogoMutation.isPending}
                          onClick={() => fileRef.current?.click()}
                        >
                          <Upload className="h-3.5 w-3.5" />
                          Upload logo
                        </Button>
                        {logoUrl && (
                          <Button
                            type="button"
                            variant="danger-outline"
                            size="sm"
                            isLoading={deleteLogoMutation.isPending}
                            onClick={() => deleteLogoMutation.mutate()}
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                            Remove
                          </Button>
                        )}
                      </div>
                    )}
                  </div>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <FormField label="Organization name" htmlFor="s-name" error={errors.general?.name?.message} required>
                    <Input id="s-name" disabled={!canEdit} {...register('general.name')} />
                  </FormField>
                  <FormField label="Email address" htmlFor="s-email" error={errors.general?.email?.message}>
                    <Input id="s-email" type="email" disabled={!canEdit} {...register('general.email')} />
                  </FormField>
                  <FormField label="Contact number" htmlFor="s-phone" error={errors.general?.phone?.message}>
                    <Input id="s-phone" disabled={!canEdit} {...register('general.phone')} />
                  </FormField>
                  <FormField label="Website" htmlFor="s-website" error={errors.general?.website?.message}>
                    <Input id="s-website" placeholder="https://example.com" disabled={!canEdit} {...register('general.website')} />
                  </FormField>
                  <FormField label="City" htmlFor="s-city">
                    <Input id="s-city" disabled={!canEdit} {...register('general.city')} />
                  </FormField>
                  <FormField label="Postal code" htmlFor="s-postal">
                    <Input id="s-postal" disabled={!canEdit} {...register('general.postal_code')} />
                  </FormField>
                </div>
                <FormField label="Business address" htmlFor="s-address">
                  <Textarea id="s-address" rows={2} disabled={!canEdit} {...register('general.address')} />
                </FormField>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="regional">
            <Card>
              <CardHeader>
                <CardTitle>Regional Settings</CardTitle>
                <CardDescription>Locale defaults used across dates, times, and future financial modules.</CardDescription>
              </CardHeader>
              <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField label="Country" htmlFor="r-country" error={errors.regional?.country?.message} required>
                  <Input id="r-country" disabled={!canEdit} {...register('regional.country')} />
                </FormField>
                <FormField label="State" htmlFor="r-state">
                  <Input id="r-state" disabled={!canEdit} {...register('regional.state')} />
                </FormField>
                <FormField label="Timezone" htmlFor="r-timezone" error={errors.regional?.timezone?.message} required>
                  <Select id="r-timezone" disabled={!canEdit} {...register('regional.timezone')}>
                    <option value="Asia/Kolkata">Asia/Kolkata (IST)</option>
                    <option value="UTC">UTC</option>
                    <option value="Asia/Dubai">Asia/Dubai</option>
                    <option value="Europe/London">Europe/London</option>
                    <option value="America/New_York">America/New_York</option>
                    <option value="America/Los_Angeles">America/Los_Angeles</option>
                  </Select>
                </FormField>
                <FormField label="Currency (ISO 4217)" htmlFor="r-currency" error={errors.regional?.currency?.message} required>
                  <Input id="r-currency" maxLength={3} disabled={!canEdit} {...register('regional.currency')} />
                </FormField>
                <FormField label="Date format" htmlFor="r-date">
                  <Select id="r-date" disabled={!canEdit} {...register('regional.date_format')}>
                    <option value="d/m/Y">DD/MM/YYYY (d/m/Y)</option>
                    <option value="m/d/Y">MM/DD/YYYY (m/d/Y)</option>
                    <option value="Y-m-d">YYYY-MM-DD (Y-m-d)</option>
                    <option value="d-M-Y">DD-MMM-YYYY (d-M-Y)</option>
                  </Select>
                </FormField>
                <FormField label="Time format" htmlFor="r-time">
                  <Select id="r-time" disabled={!canEdit} {...register('regional.time_format')}>
                    <option value="h:i A">12-hour (02:30 PM)</option>
                    <option value="H:i">24-hour (14:30)</option>
                  </Select>
                </FormField>
                <FormField label="Financial year start month" htmlFor="r-fy">
                  <Select id="r-fy" disabled={!canEdit} {...register('regional.financial_year_start_month')}>
                    {months.map((m, idx) => (
                      <option key={m} value={idx + 1}>
                        {m}
                      </option>
                    ))}
                  </Select>
                </FormField>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="preferences">
            <Card>
              <CardHeader>
                <CardTitle>Application Preferences</CardTitle>
                <CardDescription>Customize theme and table pagination defaults for this workspace.</CardDescription>
              </CardHeader>
              <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField label="Default pagination size" htmlFor="p-page">
                  <Select id="p-page" disabled={!canEdit} {...register('preferences.default_pagination_size')}>
                    <option value={10}>10 rows per page</option>
                    <option value={20}>20 rows per page</option>
                    <option value={25}>25 rows per page</option>
                    <option value={50}>50 rows per page</option>
                    <option value={100}>100 rows per page</option>
                  </Select>
                </FormField>
                <FormField label="Default theme" htmlFor="p-theme">
                  <Select id="p-theme" disabled={!canEdit} {...register('preferences.theme')}>
                    <option value="light">Light</option>
                    <option value="dark">Dark</option>
                    <option value="system">System</option>
                  </Select>
                </FormField>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>

        {canEdit && (
          <div className="mt-5 flex justify-end">
            <Button type="submit" isLoading={saveMutation.isPending}>
              Save settings
            </Button>
          </div>
        )}
      </form>
    </div>
  );
}
