import { api } from '@/lib/api';
import type { ApiResponse, User } from '@/types';

export const profileService = {
  async get(): Promise<User> {
    const { data } = await api.get<ApiResponse<User>>('/profile');
    return data.data;
  },

  async update(payload: { name: string; phone?: string | null }): Promise<User> {
    const { data } = await api.patch<ApiResponse<User>>('/profile', payload);
    return data.data;
  },

  async uploadAvatar(file: File): Promise<User> {
    const formData = new FormData();
    formData.append('image', file);
    // Let the browser/Axios set Content-Type, including the multipart boundary.
    // Manually setting multipart/form-data can make Laravel receive no image field.
    const { data } = await api.post<ApiResponse<User>>('/profile/avatar', formData);
    return data.data;
  },

  async deleteAvatar(): Promise<User> {
    const { data } = await api.delete<ApiResponse<User>>('/profile/avatar');
    return data.data;
  },
};
