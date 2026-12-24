import { api } from '@/lib/api';
import type { ApiResponse, Organization, OrganizationStatus, PaginatedResponse } from '@/types';

export interface OrganizationQuery {
  page?: number;
  per_page?: number;
  search?: string;
  status?: string;
  sort_by?: string;
  sort_dir?: 'asc' | 'desc';
}

export interface OrganizationInput {
  name: string;
  slug?: string;
  email?: string | null;
  phone?: string | null;
  website?: string | null;
  address?: string | null;
  city?: string | null;
  state?: string | null;
  country?: string | null;
  postal_code?: string | null;
  timezone?: string | null;
  currency?: string | null;
  status?: OrganizationStatus;
}

export const organizationsService = {
  async list(params: OrganizationQuery = {}): Promise<PaginatedResponse<Organization>> {
    const { data } = await api.get<PaginatedResponse<Organization>>('/organizations', { params });
    return data;
  },

  async get(id: number): Promise<Organization> {
    const { data } = await api.get<ApiResponse<Organization>>(`/organizations/${id}`);
    return data.data;
  },

  async create(payload: OrganizationInput): Promise<Organization> {
    const { data } = await api.post<ApiResponse<Organization>>('/organizations', payload);
    return data.data;
  },

  async update(id: number, payload: Partial<OrganizationInput>): Promise<Organization> {
    const { data } = await api.patch<ApiResponse<Organization>>(`/organizations/${id}`, payload);
    return data.data;
  },

  async updateStatus(id: number, status: OrganizationStatus): Promise<Organization> {
    const { data } = await api.patch<ApiResponse<Organization>>(`/organizations/${id}/status`, {
      status,
    });
    return data.data;
  },
};
