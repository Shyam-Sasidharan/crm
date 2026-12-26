import { api } from '@/lib/api';
import type { ApiResponse, EmailDelivery } from '@/types';

export type MailEncryption = 'tls' | 'ssl' | 'none';
export type MailProvider = 'gmail' | 'microsoft365' | 'zoho' | 'custom';

export interface MailSettingsInput {
  enabled: boolean;
  provider: MailProvider;
  host: string;
  port: number;
  username: string | null;
  /** Left out to keep the saved password, which the server never returns. */
  password?: string;
  encryption: MailEncryption;
  from_address: string;
  from_name: string;
  test_recipient: string | null;
}

export interface MailSettings {
  ready: boolean;
  delivers: boolean;
  source: 'crm' | 'environment';
  environment_mailer: string;
  sender: { address: string; name: string };
  /** Where the links in emails lead. */
  link_address: string;
  settings:
    | (Omit<MailSettingsInput, 'password'> & {
        password_set: boolean;
        last_tested_at: string | null;
        last_test_status: EmailDelivery['status'] | null;
        last_test_error: string | null;
        updated_at: string | null;
      })
    | null;
  recent: EmailDelivery[];
}

export const mailSettingsService = {
  async get(): Promise<MailSettings> {
    const { data } = await api.get<ApiResponse<MailSettings>>('/settings/mail');
    return data.data;
  },

  async update(payload: MailSettingsInput): Promise<MailSettings> {
    const { data } = await api.put<ApiResponse<MailSettings>>('/settings/mail', payload);
    return data.data;
  },

  async test(recipient: string): Promise<string> {
    const { data } = await api.post<ApiResponse<MailSettings>>('/settings/mail/test', { recipient });
    return data.message;
  },
};
