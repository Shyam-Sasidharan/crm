import { api } from '@/lib/api';
import type { ApiResponse, Lead, PaginatedResponse } from '@/types';

export interface LeadQuery { page?: number; per_page?: number; search?: string; archived?: boolean; priority?: string; lead_status_id?: number; lead_source_id?: number; assigned_to?: number; unassigned?: boolean; }
export interface CreateLeadInput { first_name?: string; last_name?: string; display_name?: string; company_name?: string; email?: string; phone?: string; lead_source_id: number; lead_status_id?: number; priority?: string; interest_level?: string; requirement_summary?: string; initial_note?: string; }

export const leadsService = {
  async list(params: LeadQuery = {}) { const { data } = await api.get<PaginatedResponse<Lead>>('/leads', { params }); return data; },
  async dashboard() { const { data } = await api.get<ApiResponse<{ metrics: Record<string, number>; by_status: unknown[] }>>('/leads/dashboard/summary'); return data.data; },
  async get(id: number) { const { data } = await api.get<ApiResponse<Lead>>(`/leads/${id}`); return data.data; },
  async create(payload: CreateLeadInput) { const { data } = await api.post<ApiResponse<Lead>>('/leads', payload); return data.data; },
  async update(id: number, payload: Partial<CreateLeadInput>) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}`, payload); return data.data; },
  async archive(id: number) { await api.post(`/leads/${id}/archive`); },
  async restore(id: number) { await api.post(`/leads/${id}/restore`); },
  async sources() { const { data } = await api.get<ApiResponse<Array<{ id: number; name: string }>>>('/lead-configuration/sources'); return data.data; },
};
