<?php

namespace App\Support;

use App\Enums\RoleScope;

final class PermissionRegistry
{
    public const SUPER_ADMIN_ROLE = 'Super Admin';
    public const ORG_ADMIN_ROLE = 'Organization Admin';

    /**
     * Grouped Phase 1 permissions.
     *
     * @return array<string, array{label: string, description: string, permissions: array<string, string>}>
     */
    public static function groups(): array
    {
        return [
            'dashboard' => [
                'label' => 'Dashboard',
                'description' => 'View executive and administrative summary dashboards.',
                'permissions' => [
                    'dashboard.view' => 'View dashboard summary and recent activity',
                ],
            ],
            'organizations' => [
                'label' => 'Organizations',
                'description' => 'Manage CRM organizations and workspace statuses.',
                'permissions' => [
                    'organizations.view' => 'View organizations',
                    'organizations.create' => 'Create new organizations',
                    'organizations.update' => 'Update organization details',
                    'organizations.deactivate' => 'Activate or deactivate organizations',
                ],
            ],
            'users' => [
                'label' => 'User Management',
                'description' => 'Invite, manage, assign roles, and deactivate users.',
                'permissions' => [
                    'users.view' => 'View users list and details',
                    'users.create' => 'Create and invite users',
                    'users.update' => 'Edit user profiles and status details',
                    'users.deactivate' => 'Activate or deactivate users',
                    'users.assign_roles' => 'Assign roles to users',
                ],
            ],
            'roles' => [
                'label' => 'Roles',
                'description' => 'Manage system and custom roles.',
                'permissions' => [
                    'roles.view' => 'View roles',
                    'roles.create' => 'Create custom roles',
                    'roles.update' => 'Update custom roles',
                    'roles.delete' => 'Delete unassigned custom roles',
                ],
            ],
            'permissions' => [
                'label' => 'Permissions',
                'description' => 'View and assign permissions to roles.',
                'permissions' => [
                    'permissions.view' => 'View available permissions',
                    'permissions.assign' => 'Assign permissions to roles',
                ],
            ],
            'settings' => [
                'label' => 'Settings',
                'description' => 'Configure organization-wide settings and preferences.',
                'permissions' => [
                    'settings.view' => 'View organization settings',
                    'settings.update' => 'Update organization settings and logo',
                ],
            ],
            'audit_logs' => [
                'label' => 'Audit Logs',
                'description' => 'Inspect immutable administrative audit logs.',
                'permissions' => [
                    'audit_logs.view' => 'View audit logs',
                ],
            ],
            'profile' => [
                'label' => 'Profile',
                'description' => 'Manage own account profile and password.',
                'permissions' => [
                    'profile.view' => 'View own profile',
                    'profile.update' => 'Update own profile and avatar',
                    'profile.change_password' => 'Change own password',
                ],
            ],
            'leads' => [
                'label' => 'Lead Management',
                'description' => 'Capture, qualify, assign, and manage business leads.',
                'permissions' => [
                    'leads.view' => 'View leads within the permitted organization scope',
                    'leads.view_all' => 'View all leads within the organization',
                    'leads.create' => 'Create leads',
                    'leads.update' => 'Edit lead details and requirements',
                    'leads.assign' => 'Assign and reassign leads',
                    'leads.change_status' => 'Change lead status',
                    'leads.change_priority' => 'Change lead priority',
                    'leads.qualify' => 'Update lead qualification',
                    'leads.notes' => 'Create and edit lead notes',
                    'leads.contact_outcomes' => 'Record lead contact outcomes',
                    'leads.archive' => 'Archive and restore leads',
                    'leads.bulk' => 'Perform bulk lead operations',
                    'leads.import' => 'Import leads',
                    'leads.export' => 'Export authorized leads',
                    'leads.override_duplicates' => 'Override duplicate warnings',
                    'leads.configuration' => 'Manage lead configuration',
                ],
            ],
        ];
    }

    /**
     * Flat list of all Phase 1 permission names.
     *
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        $names = [];
        foreach (self::groups() as $group) {
            foreach (array_keys($group['permissions']) as $name) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Platform-only permissions that Organization Admins cannot hold or assign.
     *
     * @return list<string>
     */
    public static function platformOnlyPermissions(): array
    {
        return [
            'organizations.create',
            'organizations.deactivate',
        ];
    }

    /**
     * Permissions a role can never lose. Super Admin always holds everything. Organization Admin
     * keeps what is needed to sign in and administer an organization's people and roles.
     *
     * @return list<string>
     */
    public static function lockedPermissions(string $systemRoleName): array
    {
        return match ($systemRoleName) {
            self::SUPER_ADMIN_ROLE => self::allPermissions(),
            self::ORG_ADMIN_ROLE => [
                'dashboard.view',
                'users.view',
                'users.create',
                'users.update',
                'users.deactivate',
                'users.assign_roles',
                'roles.view',
                'roles.create',
                'roles.update',
                'roles.delete',
                'permissions.view',
                'permissions.assign',
                'profile.view',
                'profile.update',
                'profile.change_password',
            ],
            default => [],
        };
    }

    /**
     * Default system roles for Phase 1.
     *
     * @return list<array{name: string, scope: RoleScope, description: string, permissions: list<string>}>
     */
    public static function defaultRoles(): array
    {
        $all = self::allPermissions();
        $baseProfile = [
            'dashboard.view',
            'profile.view',
            'profile.update',
            'profile.change_password',
        ];
        $leadSales = ['leads.view', 'leads.create', 'leads.update', 'leads.notes', 'leads.contact_outcomes', 'leads.change_priority'];
        $leadManager = ['leads.view', 'leads.view_all', 'leads.create', 'leads.update', 'leads.assign', 'leads.change_status', 'leads.change_priority', 'leads.qualify', 'leads.notes', 'leads.contact_outcomes', 'leads.archive', 'leads.bulk', 'leads.import', 'leads.export', 'leads.override_duplicates', 'leads.configuration'];

        $orgAdminPermissions = array_values(array_diff(
            $all,
            self::platformOnlyPermissions()
        ));

        return [
            [
                'name' => self::SUPER_ADMIN_ROLE,
                'scope' => RoleScope::Platform,
                'description' => 'Full platform-wide administrative access across all organizations.',
                'permissions' => $all,
            ],
            [
                'name' => self::ORG_ADMIN_ROLE,
                'scope' => RoleScope::Organization,
                'description' => 'Full administrative access within their assigned organization.',
                'permissions' => $orgAdminPermissions,
            ],
            [
                'name' => 'Sales Manager',
                'scope' => RoleScope::Organization,
                'description' => 'Manages sales operations and views team members.',
                'permissions' => [
                    ...$baseProfile,
                    'users.view',
                    'settings.view',
                    ...$leadManager,
                ],
            ],
            [
                'name' => 'Sales Executive',
                'scope' => RoleScope::Organization,
                'description' => 'Standard sales team member access.',
                'permissions' => [...$baseProfile, ...$leadSales],
            ],
            [
                'name' => 'Project Manager',
                'scope' => RoleScope::Organization,
                'description' => 'Coordinates projects and views team members.',
                'permissions' => [
                    ...$baseProfile,
                    'users.view',
                ],
            ],
            [
                'name' => 'Accountant',
                'scope' => RoleScope::Organization,
                'description' => 'Finance and accounting team access.',
                'permissions' => [
                    ...$baseProfile,
                    'settings.view',
                ],
            ],
            [
                'name' => 'Support Executive',
                'scope' => RoleScope::Organization,
                'description' => 'Customer support team access.',
                'permissions' => [...$baseProfile, 'leads.view'],
            ],
            [
                'name' => 'Viewer',
                'scope' => RoleScope::Organization,
                'description' => 'Read-only dashboard and personal profile access.',
                'permissions' => [...$baseProfile, 'leads.view'],
            ],
        ];
    }
}
