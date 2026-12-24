import { api } from '@/lib/api';
import type { ApiResponse, PermissionGroup, Role } from '@/types';

export interface RoleInput {
  name: string;
  description?: string | null;
  permissions: string[];
  organization_id?: number | null;
}

export const rolesService = {
  async list(): Promise<Role[]> {
    const { data } = await api.get<ApiResponse<Role[]>>('/roles');
    return data.data;
  },

  async get(id: number): Promise<Role> {
    const { data } = await api.get<ApiResponse<Role>>(`/roles/${id}`);
    return data.data;
  },

  async create(payload: RoleInput): Promise<Role> {
    const { data } = await api.post<ApiResponse<Role>>('/roles', payload);
    return data.data;
  },

  async update(id: number, payload: Partial<RoleInput>): Promise<Role> {
    const { data } = await api.patch<ApiResponse<Role>>(`/roles/${id}`, payload);
    return data.data;
  },

  async remove(id: number): Promise<void> {
    await api.delete(`/roles/${id}`);
  },

  async permissions(): Promise<PermissionGroup[]> {
    const { data } = await api.get<ApiResponse<PermissionGroup[]>>('/permissions');
    return data.data;
  },
};
