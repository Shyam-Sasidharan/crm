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

export const usersService = {
  async list(params: UserQuery = {}): Promise<PaginatedResponse<User>> {
    const { data } = await api.get<PaginatedResponse<User>>('/users', { params });
    return data;
  },

  async get(id: number): Promise<User> {
    const { data } = await api.get<ApiResponse<User>>(`/users/${id}`);
    return data.data;
  },

  async create(payload: CreateUserInput): Promise<User> {
    const { data } = await api.post<ApiResponse<User>>('/users', payload);
    return data.data;
  },

  async update(id: number, payload: UpdateUserInput): Promise<User> {
    const { data } = await api.patch<ApiResponse<User>>(`/users/${id}`, payload);
    return data.data;
  },

  async updateStatus(id: number, status: 'active' | 'inactive'): Promise<User> {
    const { data } = await api.patch<ApiResponse<User>>(`/users/${id}/status`, { status });
    return data.data;
  },

  async resendInvitation(id: number): Promise<string> {
    const { data } = await api.post<ApiResponse<User>>(`/users/${id}/resend-invitation`);
    return data.message;
  },
};
