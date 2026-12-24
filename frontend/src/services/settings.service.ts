import { api } from '@/lib/api';
import type { ApiResponse, OrganizationSettings } from '@/types';

export interface UpdateSettingsPayload {
  general?: Partial<Omit<OrganizationSettings['general'], 'slug' | 'logo_url'>>;
  regional?: Partial<OrganizationSettings['regional']>;
  preferences?: Partial<OrganizationSettings['preferences']>;
}

export const settingsService = {
  async get(): Promise<OrganizationSettings> {
    const { data } = await api.get<ApiResponse<OrganizationSettings>>('/settings');
    return data.data;
  },

  async update(payload: UpdateSettingsPayload): Promise<OrganizationSettings> {
    const { data } = await api.patch<ApiResponse<OrganizationSettings>>('/settings', payload);
    return data.data;
  },

  async uploadLogo(file: File): Promise<OrganizationSettings> {
    const formData = new FormData();
    formData.append('image', file);
    const { data } = await api.post<ApiResponse<OrganizationSettings>>('/settings/logo', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data.data;
  },

  async deleteLogo(): Promise<OrganizationSettings> {
    const { data } = await api.delete<ApiResponse<OrganizationSettings>>('/settings/logo');
    return data.data;
  },
};
