import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { Send } from 'lucide-react';
import { toast } from 'sonner';
import { mailSettingsService, type MailProvider, type MailSettings } from '@/services/mailSettings.service';
import { useAuth } from '@/hooks/useAuth';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTime } from '@/utils/format';
import { applyServerValidationErrors, getApiErrorMessage } from '@/utils/errors';

const providers: Record<MailProvider, { label: string; host?: string; hint: string }> = {
  gmail: { label: 'Gmail / Google Workspace', host: 'smtp.gmail.com', hint: 'Use an app password from your Google account. It needs 2-Step Verification.' },
  microsoft365: { label: 'Microsoft 365', host: 'smtp.office365.com', hint: 'Your Microsoft 365 administrator must allow SMTP sign-in. Microsoft is phasing out password sign-in for SMTP.' },
  zoho: { label: 'Zoho Mail', host: 'smtp.zoho.in', hint: 'Use smtp.zoho.com instead if your account is outside India. Accounts with two-factor sign-in need an app password.' },
  custom: { label: 'Other SMTP server', hint: 'Your mail provider lists these values under SMTP or outgoing mail.' },
};

const schema = z.object({
  enabled: z.boolean(),
  provider: z.enum(['gmail', 'microsoft365', 'zoho', 'custom']),
  host: z.string().trim().min(1, 'Enter the SMTP host.').max(255),
  port: z.coerce.number().int('Enter a port number.').min(1, 'Enter a port number.').max(65535, 'Enter a port number.'),
  username: z.string().trim().max(255),
  password: z.string().max(500),
  encryption: z.enum(['tls', 'ssl', 'none']),
  from_address: z.string().trim().email('Enter a valid email address.'),
  from_name: z.string().trim().min(1, 'Enter the sender name.').max(120),
  test_recipient: z.string().trim().email('Enter a valid email address.').or(z.literal('')),
});
type Values = z.output<typeof schema>;

const statusText = { accepted: 'Accepted by the mail server', failed: 'Failed', not_sent: 'Not sent' };
const typeText: Record<string, string> = {
  invitation: 'Invitation',
  verification: 'Email verification',
  welcome: 'Welcome',
  activation: 'Account activated',
  password_reset: 'Password reset',
  test: 'Test',
};

function values(data: MailSettings): Values {
  const saved = data.settings;
  return {
    enabled: saved?.enabled ?? true,
    provider: saved?.provider ?? 'gmail',
    host: saved?.host ?? 'smtp.gmail.com',
    port: saved?.port ?? 587,
    username: saved?.username ?? '',
    password: '',
    encryption: saved?.encryption ?? 'tls',
    from_address: saved?.from_address ?? '',
    from_name: saved?.from_name ?? 'Axentriq Info Solutions',
    test_recipient: saved?.test_recipient ?? '',
  };
}

export default function EmailSettingsPage() {
  const { timezone } = useAuth();
  const qc = useQueryClient();
  const [testResult, setTestResult] = useState<{ ok: boolean; text: string } | null>(null);
  const query = useQuery({ queryKey: ['settings', 'mail'], queryFn: mailSettingsService.get });
  const data = query.data;

  const { register, handleSubmit, reset, setError, setValue, getValues, trigger, watch, formState: { errors, isDirty } } = useForm<z.input<typeof schema>, unknown, Values>({
    resolver: zodResolver(schema),
  });

  // Refreshing the delivery list after a test must not throw away what is being typed.
  useEffect(() => {
    if (data) reset(values(data), { keepDirtyValues: true });
  }, [data, reset]);

  const save = useMutation({
    mutationFn: ({ password, ...rest }: Values) =>
      mailSettingsService.update({
        ...rest,
        username: rest.username || null,
        test_recipient: rest.test_recipient || null,
        ...(password ? { password } : {}),
      }),
    onSuccess: (updated) => {
      reset(values(updated));
      qc.setQueryData(['settings', 'mail'], updated);
      setTestResult(null);
      toast.success('Email settings saved.');
    },
    onError: (err) => {
      applyServerValidationErrors(err, setError);
      toast.error(getApiErrorMessage(err));
    },
  });

  const test = useMutation({
    mutationFn: mailSettingsService.test,
    onMutate: () => setTestResult(null),
    onSuccess: (text) => setTestResult({ ok: true, text }),
    onError: (err) => setTestResult({ ok: false, text: getApiErrorMessage(err) }),
    onSettled: () => qc.invalidateQueries({ queryKey: ['settings', 'mail'] }),
  });

  const sendTest = async () => {
    const recipient = getValues('test_recipient');
    if (!recipient) return setError('test_recipient', { message: 'Enter who should receive the test email.' });
    if (await trigger('test_recipient')) test.mutate(recipient.trim());
  };

  const header = <PageHeader title="Email / SMTP Configuration" description="The mail server that sends invitations, verification emails and password resets for the whole CRM." />;

  if (query.isError) return <div className="space-y-5">{header}<ErrorState message={getApiErrorMessage(query.error)} onRetry={() => query.refetch()} /></div>;
  if (!data) return <div className="space-y-5">{header}<Skeleton className="h-96 w-full" /></div>;
  if (!data.ready) return <div className="space-y-5">{header}<ErrorState message="The database update for email settings has not been applied yet." onRetry={() => query.refetch()} /></div>;

  const saved = data.settings;
  const provider = watch('provider') ?? 'gmail';
  const chosen = register('provider');
  const encryption = register('encryption');
  // A changed form is not what the server would use, so it must be saved before it is tested.
  const unsaved = isDirty && !(Object.keys(values(data)) as (keyof Values)[]).every((key) => key === 'test_recipient' || String(watch(key)) === String(values(data)[key]));

  return (
    <div className="space-y-5">
      {header}

      <Card>
        <CardHeader>
          <CardTitle>Delivery status</CardTitle>
          <CardDescription>
            {data.source === 'crm'
              ? 'The settings on this page are in use.'
              : `The settings on this page are not in use. The server's own configuration applies (${data.environment_mailer}).`}
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-2 text-sm">
          <Badge variant={data.delivers ? 'success' : 'danger'}>{data.delivers ? 'Mail server configured' : 'No email is being sent'}</Badge>
          <p>Sender: {data.sender.name} &lt;{data.sender.address}&gt;</p>
          <p>
            {saved?.last_test_status
              ? `Last test ${formatDateTime(saved.last_tested_at, timezone)}: ${statusText[saved.last_test_status]}${saved.last_test_error ? `. ${saved.last_test_error}` : ''}`
              : 'These settings have not been tested yet.'}
          </p>
          <p>Links in emails open: {data.link_address}</p>
          {/^https?:\/\/(localhost|127\.)/.test(data.link_address) && (
            <p className="font-medium text-warning">
              These links only open on the computer that runs the CRM. Before you invite people on other devices, set FRONTEND_URL on the server to an address they can reach.
            </p>
          )}
          <p className="text-muted-foreground">Emails go out immediately. No queue worker is needed.</p>
        </CardContent>
      </Card>

      <form onSubmit={handleSubmit((v) => save.mutate(v))} noValidate>
        <Card>
          <CardHeader>
            <CardTitle>Mail server</CardTitle>
            <CardDescription>{providers[provider].hint}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <label className="flex cursor-pointer items-center gap-2 text-sm">
              <input type="checkbox" className="h-4 w-4 rounded accent-primary" {...register('enabled')} />
              <span>Use these settings to send email</span>
            </label>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <FormField label="Mail provider" htmlFor="m-provider" error={errors.provider?.message} required>
                <Select
                  id="m-provider"
                  {...chosen}
                  onChange={(event) => {
                    void chosen.onChange(event);
                    const { host } = providers[event.target.value as MailProvider];
                    if (host) {
                      setValue('host', host, { shouldDirty: true });
                      setValue('port', 587, { shouldDirty: true });
                      setValue('encryption', 'tls', { shouldDirty: true });
                    }
                  }}
                >
                  {Object.entries(providers).map(([key, { label }]) => <option key={key} value={key}>{label}</option>)}
                </Select>
              </FormField>
              <FormField label="SMTP host" htmlFor="m-host" error={errors.host?.message} required>
                <Input id="m-host" autoComplete="off" {...register('host')} />
              </FormField>
              <FormField label="Encryption type" htmlFor="m-encryption" error={errors.encryption?.message} required>
                <Select
                  id="m-encryption"
                  {...encryption}
                  onChange={(event) => {
                    void encryption.onChange(event);
                    if (event.target.value !== 'none') setValue('port', event.target.value === 'ssl' ? 465 : 587, { shouldDirty: true });
                  }}
                >
                  <option value="tls">TLS / STARTTLS (port 587)</option>
                  <option value="ssl">SSL (port 465)</option>
                  <option value="none">None (local test server only)</option>
                </Select>
              </FormField>
              <FormField label="SMTP port" htmlFor="m-port" error={errors.port?.message} required>
                <Input id="m-port" type="number" min={1} max={65535} {...register('port')} />
              </FormField>
              <FormField label="SMTP username" htmlFor="m-username" error={errors.username?.message} hint="Usually the full email address." required={provider !== 'custom'}>
                <Input id="m-username" autoComplete="off" {...register('username')} />
              </FormField>
              <FormField
                label="SMTP password"
                htmlFor="m-password"
                error={errors.password?.message}
                hint={saved?.password_set ? 'A password is saved. Leave this empty to keep it.' : 'Stored encrypted and never shown again.'}
                required={provider !== 'custom'}
              >
                <Input id="m-password" type="password" autoComplete="new-password" placeholder={saved?.password_set ? '••••••••••••' : ''} {...register('password')} />
              </FormField>
              <FormField label="Sender email address" htmlFor="m-from" error={errors.from_address?.message} hint="Most providers require the same address as the username." required>
                <Input id="m-from" type="email" {...register('from_address')} />
              </FormField>
              <FormField label="Sender display name" htmlFor="m-name" error={errors.from_name?.message} required>
                <Input id="m-name" {...register('from_name')} />
              </FormField>
            </div>
            <div className="flex justify-end">
              <Button type="submit" isLoading={save.isPending}>Save email settings</Button>
            </div>
          </CardContent>
        </Card>

        <Card className="mt-5">
          <CardHeader>
            <CardTitle>Send a test email</CardTitle>
            <CardDescription>Uses the saved settings. Then open the inbox: only the received message proves delivery.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <FormField label="Test recipient email address" htmlFor="m-test" error={errors.test_recipient?.message}>
              <Input id="m-test" type="email" {...register('test_recipient')} />
            </FormField>
            <Button type="button" variant="outline" disabled={unsaved} isLoading={test.isPending} onClick={() => void sendTest()}>
              <Send className="h-4 w-4" />
              Send Test Email
            </Button>
            {unsaved && <p className="text-xs text-muted-foreground">Save your changes before you send a test.</p>}
            {testResult && (
              <p role={testResult.ok ? 'status' : 'alert'} className={`rounded-md border px-3 py-2.5 text-sm ${testResult.ok ? 'border-success/30 bg-success-soft text-success' : 'border-danger/30 bg-danger-soft text-danger'}`}>
                {testResult.text}
              </p>
            )}
          </CardContent>
        </Card>
      </form>

      <Card>
        <CardHeader>
          <CardTitle>Recent emails</CardTitle>
          <CardDescription>The last 10 account emails from every organization.</CardDescription>
        </CardHeader>
        <CardContent>
          {data.recent.length === 0 ? (
            <p className="text-sm text-muted-foreground">No emails have been recorded yet.</p>
          ) : (
            <ul className="divide-y divide-border">
              {data.recent.map((item, index) => (
                <li key={`${item.created_at}-${index}`} className="flex flex-col gap-1 py-2.5 text-sm sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                  <div className="min-w-0">
                    <p className="break-all">{typeText[item.type] ?? item.type} to {item.recipient}</p>
                    {item.error && <p className="text-xs text-danger">{item.error}</p>}
                    <p className="text-xs text-muted-foreground">{formatDateTime(item.created_at, timezone)}</p>
                  </div>
                  <Badge className="self-start" variant={item.status === 'accepted' ? 'success' : item.status === 'failed' ? 'danger' : 'warning'}>{statusText[item.status]}</Badge>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
