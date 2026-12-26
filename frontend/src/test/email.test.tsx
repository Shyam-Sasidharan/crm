import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import * as useAuthModule from '@/hooks/useAuth';
import { EmailStatus } from '@/components/users/EmailStatus';
import EmailSettingsPage from '@/pages/settings/EmailSettingsPage';
import { mailSettingsService, type MailSettings } from '@/services/mailSettings.service';
import type { User } from '@/types';

vi.mock('@/services/mailSettings.service', () => ({ mailSettingsService: { get: vi.fn(), update: vi.fn(), test: vi.fn() } }));

const saved: MailSettings = {
  ready: true, delivers: true, source: 'crm', environment_mailer: 'log', sender: { address: 'crm@example.test', name: 'Axentriq' }, link_address: 'http://localhost:5173', recent: [],
  settings: {
    enabled: true, provider: 'custom', host: 'smtp.example.test', port: 587, username: 'crm@example.test', password_set: true, encryption: 'tls',
    from_address: 'crm@example.test', from_name: 'Axentriq', test_recipient: 'owner@example.test', last_tested_at: null, last_test_status: null, last_test_error: null, updated_at: null,
  },
};
const open = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><EmailSettingsPage /></QueryClientProvider>);

beforeEach(() => {
  vi.clearAllMocks();
  vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({ timezone: 'Asia/Kolkata' } as unknown as ReturnType<typeof useAuthModule.useAuth>);
  vi.mocked(mailSettingsService.get).mockResolvedValue(saved);
  vi.mocked(mailSettingsService.update).mockResolvedValue(saved);
});

describe('email settings', () => {
  it('keeps the saved password when the field is left empty', async () => {
    open();
    const name = await screen.findByLabelText(/Sender display name/);
    await waitFor(() => expect(name).toHaveValue('Axentriq'));
    expect(screen.getByLabelText('SMTP password')).toHaveValue('');
    await userEvent.type(name, ' CRM');
    expect(screen.getByRole('button', { name: 'Send Test Email' })).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: 'Save email settings' }));
    await waitFor(() => expect(mailSettingsService.update).toHaveBeenCalled());
    expect(vi.mocked(mailSettingsService.update).mock.calls[0][0]).toMatchObject({ from_name: 'Axentriq CRM', port: 587 });
    expect(vi.mocked(mailSettingsService.update).mock.calls[0][0]).not.toHaveProperty('password');
  });

  it('shows why a test email failed', async () => {
    vi.mocked(mailSettingsService.test).mockRejectedValue(new Error('The mail server could not be reached.'));
    open();
    await waitFor(() => expect(screen.getByLabelText('Test recipient email address')).toHaveValue('owner@example.test'));
    await userEvent.click(screen.getByRole('button', { name: 'Send Test Email' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('could not be reached');
    expect(mailSettingsService.test).toHaveBeenCalledWith('owner@example.test', expect.anything());
  });

  it('says plainly when nothing is being sent', async () => {
    vi.mocked(mailSettingsService.get).mockResolvedValue({ ...saved, delivers: false, source: 'environment', settings: null });
    open();
    expect(await screen.findByText('No email is being sent')).toBeVisible();
    expect(screen.getByText(/only open on the computer that runs the CRM/)).toBeVisible();
  });
});

describe('user email status', () => {
  const user = { email_verified_at: null, invitation_status: 'expired', last_email: { status: 'failed', error: 'Reason.' } } as unknown as User;

  it('shows verification, invitation and delivery failure separately', () => {
    render(<EmailStatus user={user} timezone="Asia/Kolkata" />);
    expect(screen.getByText('Not verified')).toBeVisible();
    expect(screen.getByText('Invitation expired')).toBeVisible();
    expect(screen.getByText(/Last email not sent: Reason\./)).toBeVisible();
  });
});
