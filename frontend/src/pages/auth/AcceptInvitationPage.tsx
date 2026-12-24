import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { z } from 'zod';
import { toast } from 'sonner';
import { authService } from '@/services/auth.service';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { FormField } from '@/components/forms/FormField';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const schema = z
  .object({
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

export default function AcceptInvitationPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const token = params.get('token') ?? '';
  const email = params.get('email') ?? '';
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { password: '', password_confirmation: '' },
  });

  const onSubmit = async (values: z.infer<typeof schema>) => {
    setFormError(null);
    try {
      const message = await authService.acceptInvitation({
        email,
        token,
        password: values.password,
        password_confirmation: values.password_confirmation,
      });
      toast.success(message);
      navigate('/login', { replace: true });
    } catch (error) {
      applyServerValidationErrors(error, setError);
      setFormError(getApiErrorMessage(error));
    }
  };

  if (!token || !email) {
    return (
      <Card>
        <CardHeader>
          <CardTitle className="text-xl">Invalid invitation link</CardTitle>
          <CardDescription>
            This invitation link is incomplete or invalid. Please ask your administrator to resend your invitation.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Button asChild className="w-full" variant="outline">
            <Link to="/login">Go to sign in</Link>
          </Button>
        </CardContent>
      </Card>
    );
  }

  return (
    <Card className="border-border shadow-sm">
      <CardHeader className="space-y-1.5">
        <CardTitle className="text-xl">Activate your account</CardTitle>
        <CardDescription>
          Set a secure password for <span className="font-medium text-foreground">{email}</span> to get started.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          {formError && (
            <div role="alert" className="rounded-md border border-danger/30 bg-danger-soft px-3 py-2.5 text-sm text-danger">
              {formError}
            </div>
          )}

          <FormField
            label="Create password"
            htmlFor="password"
            error={errors.password?.message}
            hint="Minimum 12 characters with uppercase, lowercase, and numbers."
            required
          >
            <Input id="password" type="password" autoComplete="new-password" {...register('password')} />
          </FormField>

          <FormField
            label="Confirm password"
            htmlFor="password_confirmation"
            error={errors.password_confirmation?.message}
            required
          >
            <Input
              id="password_confirmation"
              type="password"
              autoComplete="new-password"
              {...register('password_confirmation')}
            />
          </FormField>

          <Button type="submit" className="w-full" isLoading={isSubmitting}>
            Activate account
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}
