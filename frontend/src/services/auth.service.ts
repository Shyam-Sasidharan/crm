import { api, ensureCsrfCookie } from '@/lib/api';
import type { ApiResponse, AuthPayload } from '@/types';

export interface LoginInput {
  email: string;
  password: string;
  remember?: boolean;
}

export const authService = {
  async login(input: LoginInput): Promise<AuthPayload> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<AuthPayload>>('/auth/login', input);
    return data.data;
  },

  async logout(): Promise<void> {
    await ensureCsrfCookie();
    await api.post('/auth/logout');
  },

  async me(): Promise<AuthPayload> {
    const { data } = await api.get<ApiResponse<AuthPayload>>('/auth/me');
    return data.data;
  },

  async forgotPassword(email: string): Promise<string> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<null>>('/auth/forgot-password', { email });
    return data.message;
  },

  async resetPassword(payload: {
    email: string;
    token: string;
    password: string;
    password_confirmation: string;
  }): Promise<string> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<null>>('/auth/reset-password', payload);
    return data.message;
  },

  async changePassword(payload: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }): Promise<string> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<null>>('/auth/change-password', payload);
    return data.message;
  },

  async acceptInvitation(payload: {
    email: string;
    token: string;
    password: string;
    password_confirmation: string;
  }): Promise<string> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<null>>('/auth/accept-invitation', payload);
    return data.message;
  },

  async verifyEmail(id: string, hash: string, signed: { expires: string; signature: string }): Promise<string> {
    const { data } = await api.get<ApiResponse<null>>(`/auth/verify-email/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, { params: signed });
    return data.message;
  },

  async resendVerification(): Promise<string> {
    await ensureCsrfCookie();
    const { data } = await api.post<ApiResponse<null>>('/auth/email/verification-notification');
    return data.message;
  },
};
