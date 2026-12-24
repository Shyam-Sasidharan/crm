import { api } from '@/lib/api';
import type { ApiResponse, AuditLog, PaginatedResponse } from '@/types';

export interface AuditLogQuery {
  page?: number;
  per_page?: number;
  search?: string;
  action?: string;
  date_from?: string;
  date_to?: string;
}

export const auditLogsService = {
  async list(params: AuditLogQuery = {}): Promise<PaginatedResponse<AuditLog>> {
    const { data } = await api.get<PaginatedResponse<AuditLog>>('/audit-logs', { params });
    return data;
  },

  async get(id: number): Promise<AuditLog> {
    const { data } = await api.get<ApiResponse<AuditLog>>(`/audit-logs/${id}`);
    return data.data;
  },
};
