import { api } from '@/lib/api';
import type { ApiResponse, AuditLog, DashboardSummary } from '@/types';

export const dashboardService = {
  async summary(): Promise<DashboardSummary> {
    const { data } = await api.get<ApiResponse<DashboardSummary>>('/dashboard/summary');
    return data.data;
  },

  async recentActivity(): Promise<AuditLog[]> {
    const { data } = await api.get<ApiResponse<AuditLog[]>>('/dashboard/recent-activity');
    return data.data;
  },
};
