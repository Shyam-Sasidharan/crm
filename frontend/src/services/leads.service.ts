import { api } from '@/lib/api';
import type { ApiResponse, Lead, LifecycleCategory, PaginatedResponse } from '@/types';

export interface LeadFilters {
  search?: string; archived?: 1; priority?: string; lead_status_id?: string; lead_source_id?: string; assigned_to?: string; unassigned?: 1; mine?: 1;
  interest_level?: string; interest_id?: string; country_code?: string; state?: string; city?: string; created_from?: string; created_to?: string;
  contacted_from?: string; contacted_to?: string; budget_min?: string; budget_max?: string; budget_currency?: string; sort?: string; direction?: string;
}
export interface LeadQuery extends LeadFilters { page?: number; per_page?: number }

export interface LeadInput {
  first_name?: string | null; last_name?: string | null; display_name?: string | null; company_name?: string | null; designation?: string | null; email?: string | null;
  phone?: string | null; alternate_phone?: string | null; whatsapp_number?: string | null; website?: string | null; business_type?: string | null; industry?: string | null;
  address?: string | null; city?: string | null; state?: string | null; country_code?: string | null; postal_code?: string | null; preferred_language?: string | null; preferred_contact_method?: string | null; lead_source_id: number;
  lead_status_id?: number; priority?: string; interest_level?: string; interest_ids?: number[]; assigned_to?: number | null; requirement_summary?: string | null;
  estimated_budget_min?: string | null; estimated_budget_max?: string | null; budget_currency?: string | null; expected_start_date?: string | null;
  expected_completion_date?: string | null; decision_maker?: string | null; initial_note?: string | null; attribution?: Record<string, string>;
  override_duplicate?: boolean; duplicate_override_reason?: string;
}
export type CreateLeadInput = LeadInput;

export interface DuplicateResult {
  matches: Array<Pick<Lead, 'id' | 'lead_number' | 'display_name' | 'company_name' | 'email' | 'phone'> & { archived: boolean }>;
  restricted_count: number;
  can_override: boolean;
}
export type ConfigurationType = 'sources' | 'statuses' | 'interests' | 'reasons';
export interface ConfigurationItem {
  id: number; name: string; slug: string; description?: string | null; color?: string | null; lifecycle_category?: LifecycleCategory; is_active: boolean;
  is_default?: boolean; is_system?: boolean; sort_order: number; leads_count?: number;
}
interface Named { id: number; name: string }
export interface LeadNote { id: number; content: string; user?: Named; created_at: string; updated_at: string; edited: boolean; can_edit: boolean }
export interface LeadHistory {
  status_history: Array<{ id: number; created_at: string; change_reason?: string | null; previous_status?: Named | null; new_status?: Named; changer?: Named | null }>;
  assignments: Array<{ id: number; assigned_at: string; assignment_reason?: string | null; previous_user?: Named | null; assigned_user?: Named | null; assigner?: Named | null }>;
  contact_outcomes: Array<{ id: number; outcome: string; notes?: string | null; contacted_at: string; user?: Named }>;
  audit: Array<{ id: number; action: string; created_at: string; user?: Named | null }>;
}
export interface Breakdown { id?: number; name: string; color?: string | null; total: number }
export interface LeadDashboard {
  metrics: Record<'total_active' | 'new' | 'assigned' | 'unassigned' | 'contacted' | 'qualified' | 'on_hold' | 'disqualified' | 'qualification_rate', number>;
  by_status: Breakdown[]; by_source: Breakdown[]; by_priority: Breakdown[]; by_interest: Breakdown[];
  trend: Array<{ date: string; total: number }>; recent_leads: Lead[];
  staff_performance: Array<{ id: number; name: string; currently_assigned: number; new_assignments: number; contacted: number; qualified: number; disqualified: number; uncontacted: number }>;
}
export interface BulkResult {
  affected: number; skipped_count: number; failed_count: number;
  skipped: Array<{ id: number; lead_number?: string; reason: string }>; failed: Array<{ id: number; lead_number?: string; reason: string }>;
}
export interface ImportPreview {
  batch_id: number; headers: string[]; mapping: Record<string, string>; fields: string[]; sample: Array<Record<string, string | number>>;
  total_rows: number; valid_rows: number; invalid_rows: number; possible_duplicates: number; errors: Array<{ row: number; error: string }>;
}
export interface ImportResult { batch_id: number; imported: number; updated: number; skipped: number; failed: number }
export interface ImportBatch {
  id: number; original_filename: string; status: string; total_rows: number; imported_rows: number; updated_rows: number; duplicate_rows: number; failed_rows: number;
  created_at: string; importer?: Named;
}
export type DuplicatePolicy = 'skip' | 'update' | 'create';

const data = async <T>(request: Promise<{ data: ApiResponse<T> }>): Promise<T> => (await request).data.data;

export const leadsService = {
  list: async (params: LeadQuery = {}) => (await api.get<PaginatedResponse<Lead>>('/leads', { params })).data,
  dashboard: (params: { from?: string; to?: string } = {}) => data(api.get<ApiResponse<LeadDashboard>>('/leads/dashboard/summary', { params })),
  get: (id: number) => data(api.get<ApiResponse<Lead>>(`/leads/${id}`)),
  create: (payload: LeadInput) => data(api.post<ApiResponse<Lead>>('/leads', payload)),
  update: (id: number, payload: Partial<LeadInput>) => data(api.patch<ApiResponse<Lead>>(`/leads/${id}`, payload)),
  assign: (id: number, assigned_to: number | null, reason?: string) => data(api.patch<ApiResponse<Lead>>(`/leads/${id}/assignment`, { assigned_to, reason })),
  status: (id: number, lead_status_id: number, extra: Record<string, unknown> = {}) => data(api.patch<ApiResponse<Lead>>(`/leads/${id}/status`, { lead_status_id, ...extra })),
  priority: (id: number, priority: string) => data(api.patch<ApiResponse<Lead>>(`/leads/${id}/priority`, { priority })),
  qualification: (id: number, payload: Record<string, unknown>) => data(api.patch<ApiResponse<Lead>>(`/leads/${id}/qualification`, payload)),
  notes: (id: number) => data(api.get<ApiResponse<LeadNote[]>>(`/leads/${id}/notes`)),
  addNote: (id: number, content: string) => data(api.post<ApiResponse<LeadNote>>(`/leads/${id}/notes`, { content })),
  updateNote: (id: number, noteId: number, content: string) => data(api.patch<ApiResponse<LeadNote>>(`/leads/${id}/notes/${noteId}`, { content })),
  contactOutcome: (id: number, outcome: string, notes?: string) => data(api.post<ApiResponse<unknown>>(`/leads/${id}/contact-outcomes`, { outcome, notes })),
  history: (id: number) => data(api.get<ApiResponse<LeadHistory>>(`/leads/${id}/history`)),
  archive: (id: number, reason?: string) => data(api.post<ApiResponse<null>>(`/leads/${id}/archive`, { reason })),
  restore: (id: number) => data(api.post<ApiResponse<Lead>>(`/leads/${id}/restore`)),
  bulk: (operation: 'assign' | 'status' | 'priority' | 'archive', payload: Record<string, unknown>) => data(api.post<ApiResponse<BulkResult>>(`/leads/bulk/${operation}`, payload)),
  export: async (params: LeadFilters & { ids?: number[] }, format: 'csv' | 'xlsx') =>
    (await api.get<Blob>('/leads/export', { params: { ...params, format }, responseType: 'blob' })).data,
  assignableUsers: () => data(api.get<ApiResponse<Named[]>>('/leads/assignable-users')),
  sources: () => leadsService.configuration('sources'),
  statuses: () => leadsService.configuration('statuses'),
  interests: () => leadsService.configuration('interests'),
  configuration: (type: ConfigurationType) => data(api.get<ApiResponse<ConfigurationItem[]>>(`/lead-configuration/${type}`)),
  createConfiguration: (type: ConfigurationType, payload: Record<string, unknown>) => data(api.post<ApiResponse<ConfigurationItem>>(`/lead-configuration/${type}`, payload)),
  updateConfiguration: (type: ConfigurationType, id: number, payload: Record<string, unknown>) =>
    data(api.patch<ApiResponse<ConfigurationItem>>(`/lead-configuration/${type}/${id}`, payload)),
  importPreview: (file: File) => {
    const body = new FormData();
    body.append('file', file);
    return data(api.post<ApiResponse<ImportPreview>>('/leads/import/preview', body));
  },
  importValidate: (batch_id: number, mapping: Record<string, string>) => data(api.post<ApiResponse<ImportPreview>>('/leads/import/validate', { batch_id, mapping })),
  importConfirm: (batch_id: number, duplicate_policy: DuplicatePolicy, mapping?: Record<string, string>) =>
    data(api.post<ApiResponse<ImportResult>>('/leads/import/confirm', { batch_id, duplicate_policy, mapping })),
  importHistory: async (page: number) => (await api.get<PaginatedResponse<ImportBatch>>('/leads/import', { params: { page } })).data,
  importErrors: async (batchId: number) => (await api.get<Blob>(`/leads/import/${batchId}/errors`, { params: { format: 'csv' }, responseType: 'blob' })).data,
  importTemplate: async (format: 'csv' | 'xlsx') => (await api.get<Blob>(`/leads/import/template/${format}`, { responseType: 'blob' })).data,
};
