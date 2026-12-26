import { api } from '@/lib/api';
import type { ApiResponse, PaginatedResponse, User, UserStatus } from '@/types';

export interface UserQuery {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  role?: string;
  sort_by?: string;
  sort_dir?: 'asc' | 'desc';
}

export interface CreateUserInput {
  organization_id?: number | null;
  name: string;
  email: string;
  phone?: string | null;
  status?: UserStatus;
  roles: string[];
  send_invitation: boolean;
  password?: string;
  password_confirmation?: string;
}

export interface UpdateUserInput {
  organization_id?: number | null;
  name?: string;
  email?: string;
  phone?: string | null;
  status?: UserStatus;
  roles?: string[];
}

export interface EmailedUser {
  message: string;
  /** False when an email belonged to the action but did not leave the CRM. */
  delivered: boolean;
}

const emailed = ({ message, data }: ApiResponse<User>): EmailedUser => ({
  message,
  delivered: !data.last_email || data.last_email.status === 'accepted',
});

export const usersService = {
  async list(params: UserQuery = {}): Promise<PaginatedResponse<User>> {
    const { data } = await api.get<PaginatedResponse<User>>('/users', { params });
    return data;
  },

  async get(id: number): Promise<User> {
    const { data } = await api.get<ApiResponse<User>>(`/users/${id}`);
    return data.data;
  },

  async create(payload: CreateUserInput): Promise<EmailedUser> {
    const { data } = await api.post<ApiResponse<User>>('/users', payload);
    return emailed(data);
  },

  async update(id: number, payload: UpdateUserInput): Promise<EmailedUser> {
    const { data } = await api.patch<ApiResponse<User>>(`/users/${id}`, payload);
    return emailed(data);
  },

  async updateStatus(id: number, status: 'active' | 'inactive'): Promise<User> {
    const { data } = await api.patch<ApiResponse<User>>(`/users/${id}/status`, { status });
    return data.data;
  },

  async resendInvitation(id: number): Promise<EmailedUser> {
    const { data } = await api.post<ApiResponse<User>>(`/users/${id}/resend-invitation`);
    return emailed(data);
  },

  async resendVerification(id: number): Promise<EmailedUser> {
    const { data } = await api.post<ApiResponse<User>>(`/users/${id}/resend-verification`);
    return emailed(data);
  },

  async revokeInvitation(id: number): Promise<string> {
    const { data } = await api.post<ApiResponse<User>>(`/users/${id}/revoke-invitation`);
    return data.message;
  },
};
