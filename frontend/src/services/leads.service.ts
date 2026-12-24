import { api } from '@/lib/api';
import type { ApiResponse, Lead, PaginatedResponse } from '@/types';

export interface LeadQuery { page?: number; per_page?: number; search?: string; archived?: boolean; priority?: string; lead_status_id?: number; lead_source_id?: number; assigned_to?: number; unassigned?: boolean; interest_level?: string; interest_id?: number; country_code?: string; state?: string; city?: string; created_from?: string; created_to?: string; contacted_from?: string; contacted_to?: string; budget_min?: number; budget_max?: number; budget_currency?: string; sort?: string; direction?: 'asc'|'desc'; }
export interface CreateLeadInput { first_name?: string; last_name?: string; display_name?: string; company_name?: string; email?: string; phone?: string; lead_source_id: number; lead_status_id?: number; priority?: string; interest_level?: string; requirement_summary?: string; initial_note?: string; }

export const leadsService = {
  async list(params: LeadQuery = {}) { const { data } = await api.get<PaginatedResponse<Lead>>('/leads', { params }); return data; },
  async dashboard() { const { data } = await api.get<ApiResponse<{ metrics: Record<string, number>; by_status: unknown[]; recent_leads: unknown[]; staff_performance: unknown[] }>>('/leads/dashboard/summary'); return data.data; },
  async get(id: number) { const { data } = await api.get<ApiResponse<Lead>>(`/leads/${id}`); return data.data; },
  async create(payload: CreateLeadInput) { const { data } = await api.post<ApiResponse<Lead>>('/leads', payload); return data.data; },
  async update(id: number, payload: Partial<CreateLeadInput>) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}`, payload); return data.data; },
  async assign(id: number, assigned_to: number) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}/assignment`, { assigned_to }); return data.data; },
  async status(id: number, lead_status_id: number, extra: Record<string, unknown> = {}) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}/status`, { lead_status_id, ...extra }); return data.data; },
  async priority(id: number, priority: Lead['priority']) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}/priority`, { priority }); return data.data; },
  async qualification(id: number, payload: Record<string, unknown>) { const { data } = await api.patch<ApiResponse<Lead>>(`/leads/${id}/qualification`, payload); return data.data; },
  async notes(id: number) { const { data } = await api.get<ApiResponse<Array<{ id: number; content: string; user?: { name: string }; created_at: string }>>>(`/leads/${id}/notes`); return data.data; },
  async addNote(id: number, content: string) { const { data } = await api.post<ApiResponse<unknown>>(`/leads/${id}/notes`, { content }); return data.data; },
  async contactOutcome(id: number, outcome: string, notes?: string) { const { data } = await api.post<ApiResponse<unknown>>(`/leads/${id}/contact-outcomes`, { outcome, notes }); return data.data; },
  async archive(id: number) { await api.post(`/leads/${id}/archive`); },
  async restore(id: number) { await api.post(`/leads/${id}/restore`); },
  async bulk(operation: 'assign'|'status'|'priority'|'archive', payload: Record<string, unknown>) { const { data }=await api.post<ApiResponse<{affected:number}>>(`/leads/bulk/${operation}`,payload); return data.data; },
  async export(params: Record<string, unknown> = {}, format: 'csv'|'xlsx'='csv') { const response=await api.get('/leads/export',{params:{...params,format},responseType:'blob'}); return response.data as Blob; },
  async sources() { const { data } = await api.get<ApiResponse<Array<{ id: number; name: string }>>>('/lead-configuration/sources'); return data.data; },
  async statuses() { const { data } = await api.get<ApiResponse<Array<{ id: number; name: string; color?: string | null }>>>('/lead-configuration/statuses'); return data.data; },
  async interests() { const { data } = await api.get<ApiResponse<Array<{ id: number; name: string }>>>('/lead-configuration/interests'); return data.data; },
  async configuration(type: 'sources'|'statuses'|'interests'|'reasons') { const { data } = await api.get<ApiResponse<Array<{ id:number; name:string; description?:string|null; color?:string|null; lifecycle_category?:string|null; is_active:boolean; is_default?:boolean; sort_order:number; leads_count?:number }>>>(`/lead-configuration/${type}`); return data.data; },
  async createConfiguration(type: string, payload: Record<string, unknown>) { const { data } = await api.post<ApiResponse<unknown>>(`/lead-configuration/${type}`, payload); return data.data; },
  async updateConfiguration(type: string, id: number, payload: Record<string, unknown>) { const { data } = await api.patch<ApiResponse<unknown>>(`/lead-configuration/${type}/${id}`, payload); return data.data; },
  async importPreview(file: File) { const body=new FormData(); body.append('file',file); const { data }=await api.post<ApiResponse<{batch_id:number;headers:string[];mapping:Record<string,string>;sample:unknown[];total_rows:number;valid_rows:number;invalid_rows:number;possible_duplicates:number}>>('/leads/import/preview',body); return data.data; },
  async importConfirm(batch_id:number, duplicate_policy:'skip'|'update'|'create', mapping?: Record<string, string>) { const { data }=await api.post<ApiResponse<Record<string,number>>>('/leads/import/confirm',{batch_id,duplicate_policy,mapping}); return data.data; },
};
