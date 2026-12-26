import type { LucideIcon } from 'lucide-react';
import {
  Building2,
  ClipboardList,
  Mail,
  LayoutDashboard,
  UserRoundSearch,
  Settings,
  ShieldCheck,
  UserCircle,
  Users,
  UserCheck,
  UserMinus,
  Archive,
  Upload,
  SlidersHorizontal,
} from 'lucide-react';

export interface NavItem {
  label: string;
  to: string;
  icon: LucideIcon;
  permission?: string;
  superAdminOnly?: boolean;
}

export interface NavSection {
  title?: string;
  items: NavItem[];
}

export const navigationSections: NavSection[] = [
  {
    items: [
      {
        label: 'Dashboard',
        to: '/',
        icon: LayoutDashboard,
        permission: 'dashboard.view',
      },
    ],
  },
  {
    title: 'Lead Management',
    items: [
      { label: 'Lead Dashboard', to: '/leads/dashboard', icon: UserRoundSearch, permission: 'leads.view' },
      { label: 'All Leads', to: '/leads', icon: Users, permission: 'leads.view' },
      { label: 'My Leads', to: '/leads/mine', icon: UserCheck, permission: 'leads.view' },
      { label: 'Unassigned Leads', to: '/leads/unassigned', icon: UserMinus, permission: 'leads.view_all' },
      { label: 'Archived Leads', to: '/leads/archived', icon: Archive, permission: 'leads.archive' },
      { label: 'Import Leads', to: '/leads/import', icon: Upload, permission: 'leads.import' },
      { label: 'Lead Configuration', to: '/lead-configuration', icon: SlidersHorizontal, permission: 'leads.configuration' },
    ],
  },
  {
    title: 'Administration',
    items: [
      {
        label: 'Organizations',
        to: '/organizations',
        icon: Building2,
        permission: 'organizations.view',
      },
      {
        label: 'User Management',
        to: '/users',
        icon: Users,
        permission: 'users.view',
      },
      {
        label: 'Roles & Permissions',
        to: '/roles',
        icon: ShieldCheck,
        permission: 'roles.view',
      },
      {
        label: 'Audit Logs',
        to: '/audit-logs',
        icon: ClipboardList,
        permission: 'audit_logs.view',
      },
    ],
  },
  {
    title: 'Settings',
    items: [
      {
        label: 'Organization Settings',
        to: '/settings',
        icon: Settings,
        permission: 'settings.view',
      },
      {
        label: 'Email / SMTP',
        to: '/settings/email',
        icon: Mail,
        superAdminOnly: true,
      },
      {
        label: 'My Profile',
        to: '/profile',
        icon: UserCircle,
        permission: 'profile.view',
      },
    ],
  },
];
