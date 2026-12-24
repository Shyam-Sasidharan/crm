export type UserStatus = 'active' | 'inactive' | 'pending';
export type OrganizationStatus = 'active' | 'inactive';
export type RoleScope = 'platform' | 'organization';
export type ThemePreference = 'light' | 'dark' | 'system';

export interface ApiResponse<T> {
  success: boolean;
  message: string;
  data: T;
}

export interface Lead {
  id: number;
  lead_number: string;
  display_name: string;
  company_name?: string | null;
  email?: string | null;
  phone?: string | null;
  city?: string | null;
  priority: 'low' | 'medium' | 'high' | 'urgent';
  interest_level: 'cold' | 'warm' | 'hot' | 'unknown';
  qualification_score?: number | null;
  lead_source_id: number;
  lead_status_id: number;
  source?: { id: number; name: string };
  status?: { id: number; name: string; color?: string | null };
  assignee?: { id: number; name: string } | null;
  created_at: string;
  last_contacted_at?: string | null;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface PaginatedResponse<T> {
  success: boolean;
  message?: string;
  data: T[];
  meta: PaginationMeta;
}

export interface ApiErrorPayload {
  success: false;
  message: string;
  errors?: Record<string, string[]>;
}

export interface OrganizationSummary {
  id: number;
  name: string;
  slug: string;
  logo_url: string | null;
  timezone: string;
  currency: string;
  country?: string;
  status: OrganizationStatus;
}

export interface Organization extends OrganizationSummary {
  email: string | null;
  phone: string | null;
  website: string | null;
  address: string | null;
  city: string | null;
  state: string | null;
  country: string;
  postal_code: string | null;
  status_label: string;
  users_count?: number;
  created_at: string;
  updated_at: string;
}

export interface RoleRef {
  id: number;
  name: string;
  scope: RoleScope;
  is_system: boolean;
}

export interface Role extends RoleRef {
  organization_id: number | null;
  description: string | null;
  users_count?: number;
  permissions: string[];
  created_at: string;
  updated_at: string;
}

export interface PermissionItem {
  name: string;
  description: string;
  platform_only: boolean;
}

export interface PermissionGroup {
  module: string;
  label: string;
  description: string;
  permissions: PermissionItem[];
}

export interface User {
  id: number;
  organization_id: number | null;
  organization?: OrganizationSummary | null;
  name: string;
  email: string;
  phone: string | null;
  avatar_url: string | null;
  status: UserStatus;
  status_label: string;
  is_super_admin: boolean;
  email_verified_at: string | null;
  last_login_at: string | null;
  invitation_sent_at: string | null;
  invitation_pending: boolean;
  roles: RoleRef[];
  permissions?: string[];
  created_at: string;
  updated_at: string;
}

export interface OrganizationSettings {
  general: {
    name: string;
    slug: string;
    email: string | null;
    phone: string | null;
    website: string | null;
    logo_url: string | null;
    address: string | null;
    city: string | null;
    state: string | null;
    country: string | null;
    postal_code: string | null;
  };
  regional: {
    country: string;
    state: string | null;
    timezone: string;
    currency: string;
    date_format: string;
    time_format: string;
    financial_year_start_month: number;
  };
  preferences: {
    default_pagination_size: number;
    app_display_name: string;
    theme: ThemePreference;
  };
}

export interface AuthPayload {
  user: User;
  settings: OrganizationSettings | null;
}

export interface DashboardSummary {
  metrics: {
    total_users: number;
    active_users: number;
    inactive_users: number;
    pending_users: number;
    total_roles: number;
  };
  organization_stats: {
    total: number;
    active: number;
    inactive: number;
  } | null;
  organization: OrganizationSummary | null;
  recent_users: User[];
}

export interface AuditLog {
  id: number;
  organization_id: number | null;
  organization?: { id: number; name: string } | null;
  user_id: number | null;
  user?: { id: number; name: string; email: string } | null;
  action: string;
  subject_type: string | null;
  subject_id: number | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  user_agent: string | null;
  created_at: string;
}
