import { useRef } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation } from '@tanstack/react-query';
import { z } from 'zod';
import { Trash2, Upload } from 'lucide-react';
import { toast } from 'sonner';
import { profileService } from '@/services/profile.service';
import { authService } from '@/services/auth.service';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/common/PageHeader';
import { FormField } from '@/components/forms/FormField';
import { Avatar } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/utils/format';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const profileSchema = z.object({
  name: z.string().trim().min(2, 'Full name is required.').max(255),
  phone: z.string().trim().max(50).optional().or(z.literal('')),
});

const passwordSchema = z
  .object({
    current_password: z.string().min(1, 'Current password is required.'),
    password: z
      .string()
      .min(12, 'Password must be at least 12 characters.')
      .regex(/[A-Z]/, 'Include at least one uppercase letter.')
      .regex(/[a-z]/, 'Include at least one lowercase letter.')
      .regex(/\d/, 'Include at least one number.'),
    password_confirmation: z.string(),
  })
  .refine((data) => data.password === data.password_confirmation, {
    message: 'Passwords do not match.',
    path: ['password_confirmation'],
  });

type ProfileValues = z.infer<typeof profileSchema>;
type PasswordValues = z.infer<typeof passwordSchema>;

export default function ProfilePage() {
  const { user, timezone, updateUserCache, hasPermission } = useAuth();
  const fileRef = useRef<HTMLInputElement>(null);
  const canEdit = hasPermission('profile.update');
  const canChangePassword = hasPermission('profile.change_password');

  const profileForm = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    defaultValues: {
      name: user?.name ?? '',
      phone: user?.phone ?? '',
    },
  });

  const passwordForm = useForm<PasswordValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: {
      current_password: '',
      password: '',
      password_confirmation: '',
    },
  });

  const updateProfileMutation = useMutation({
    mutationFn: (values: ProfileValues) =>
      profileService.update({ name: values.name, phone: values.phone || null }),
    onSuccess: (updated) => {
      updateUserCache(updated);
      toast.success('Profile updated successfully.');
    },
    onError: (err) => {
      applyServerValidationErrors(err, profileForm.setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const uploadAvatarMutation = useMutation({
    mutationFn: (file: File) => profileService.uploadAvatar(file),
    onSuccess: (updated) => {
      updateUserCache(updated);
      toast.success('Profile photo updated.');
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const deleteAvatarMutation = useMutation({
    mutationFn: profileService.deleteAvatar,
    onSuccess: (updated) => {
      updateUserCache(updated);
      toast.success('Profile photo removed.');
    },
    onError: (err) => toast.error(getApiErrorMessage(err)),
  });

  const changePasswordMutation = useMutation({
    mutationFn: (values: PasswordValues) => authService.changePassword(values),
    onSuccess: (msg) => {
      toast.success(msg);
      passwordForm.reset();
    },
    onError: (err) => {
      applyServerValidationErrors(err, passwordForm.setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="My Profile"
        description="Manage your personal information, avatar, and account security."
      />

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {/* Account Overview */}
        <Card>
          <CardHeader>
            <CardTitle>Account Summary</CardTitle>
            <CardDescription>Read-only workspace and access details.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="flex flex-col items-center gap-3 text-center">
              <Avatar name={user?.name ?? 'User'} src={user?.avatar_url} size="xl" />
              <div>
                <p className="font-semibold text-foreground">{user?.name}</p>
                <p className="text-xs text-muted-foreground">{user?.email}</p>
              </div>
              {canEdit && (
                <div className="flex flex-wrap justify-center gap-2">
                  <input
                    ref={fileRef}
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className="hidden"
                    onChange={(e) => {
                      const file = e.target.files?.[0];
                      if (file) uploadAvatarMutation.mutate(file);
                      e.target.value = '';
                    }}
                  />
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    isLoading={uploadAvatarMutation.isPending}
                    onClick={() => fileRef.current?.click()}
                  >
                    <Upload className="h-3.5 w-3.5" />
                    Upload photo
                  </Button>
                  {user?.avatar_url && (
                    <Button
                      type="button"
                      variant="danger-outline"
                      size="sm"
                      isLoading={deleteAvatarMutation.isPending}
                      onClick={() => deleteAvatarMutation.mutate()}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                      Remove
                    </Button>
                  )}
                </div>
              )}
            </div>

            <div className="space-y-2.5 border-t border-border pt-4 text-xs">
              <div className="flex items-center justify-between gap-2">
                <span className="text-muted-foreground">Organization</span>
                <span className="font-medium text-foreground">
                  {user?.organization?.name ?? 'Platform'}
                </span>
              </div>
              <div className="flex items-center justify-between gap-2">
                <span className="text-muted-foreground">Assigned Roles</span>
                <div className="flex flex-wrap justify-end gap-1">
                  {user?.roles?.map((r) => (
                    <Badge key={r.id} variant="default">
                      {r.name}
                    </Badge>
                  ))}
                </div>
              </div>
              <div className="flex items-center justify-between gap-2">
                <span className="text-muted-foreground">Last Login</span>
                <span className="font-medium text-foreground">
                  {formatDateTime(user?.last_login_at, timezone)}
                </span>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Edit Forms */}
        <div className="space-y-6 lg:col-span-2">
          <Card>
            <CardHeader>
              <CardTitle>Personal Details</CardTitle>
              <CardDescription>Update your display name and phone number.</CardDescription>
            </CardHeader>
            <CardContent>
              <form
                onSubmit={profileForm.handleSubmit((v) => updateProfileMutation.mutate(v))}
                className="space-y-4"
              >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <FormField
                    label="Full name"
                    htmlFor="pr-name"
                    error={profileForm.formState.errors.name?.message}
                    required
                  >
                    <Input id="pr-name" disabled={!canEdit} {...profileForm.register('name')} />
                  </FormField>
                  <FormField
                    label="Phone number"
                    htmlFor="pr-phone"
                    error={profileForm.formState.errors.phone?.message}
                  >
                    <Input id="pr-phone" disabled={!canEdit} {...profileForm.register('phone')} />
                  </FormField>
                </div>
                <FormField label="Email address" htmlFor="pr-email" hint="Contact your administrator to change your email.">
                  <Input id="pr-email" value={user?.email ?? ''} disabled />
                </FormField>
                {canEdit && (
                  <div className="flex justify-end">
                    <Button type="submit" isLoading={updateProfileMutation.isPending}>
                      Save profile
                    </Button>
                  </div>
                )}
              </form>
            </CardContent>
          </Card>

          {canChangePassword && (
            <Card>
              <CardHeader>
                <CardTitle>Change Password</CardTitle>
                <CardDescription>
                  Use at least 12 characters with uppercase letters, lowercase letters, and numbers.
                </CardDescription>
              </CardHeader>
              <CardContent>
                <form
                  onSubmit={passwordForm.handleSubmit((v) => changePasswordMutation.mutate(v))}
                  className="space-y-4"
                >
                  <FormField
                    label="Current password"
                    htmlFor="pw-current"
                    error={passwordForm.formState.errors.current_password?.message}
                    required
                  >
                    <Input
                      id="pw-current"
                      type="password"
                      autoComplete="current-password"
                      {...passwordForm.register('current_password')}
                    />
                  </FormField>
                  <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField
                      label="New password"
                      htmlFor="pw-new"
                      error={passwordForm.formState.errors.password?.message}
                      required
                    >
                      <Input
                        id="pw-new"
                        type="password"
                        autoComplete="new-password"
                        {...passwordForm.register('password')}
                      />
                    </FormField>
                    <FormField
                      label="Confirm new password"
                      htmlFor="pw-confirm"
                      error={passwordForm.formState.errors.password_confirmation?.message}
                      required
                    >
                      <Input
                        id="pw-confirm"
                        type="password"
                        autoComplete="new-password"
                        {...passwordForm.register('password_confirmation')}
                      />
                    </FormField>
                  </div>
                  <div className="flex justify-end">
                    <Button type="submit" isLoading={changePasswordMutation.isPending}>
                      Update password
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>
          )}
        </div>
      </div>
    </div>
  );
}
