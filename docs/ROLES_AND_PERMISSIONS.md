# Roles and Permissions Matrix

## Default System Roles

All system roles are seeded idempotently by `Database\Seeders\RolePermissionSeeder` with `is_system = true`. System roles cannot be deleted or modified by organization administrators.

## Who can change what

| Role | Super Admin | Organization administrators |
| --- | --- | --- |
| Super Admin | Description only. It always holds every permission. | Not visible |
| Organization Admin | Description and permissions, except the essential ones below | View only |
| Other system roles | Description and permissions | View only |
| Shared custom roles (all organizations) | Everything | View only |
| Custom roles of an organization | Everything, in every organization | Everything, in their own organization |

- System roles can never be renamed or deleted.
- Organization Admin always keeps `dashboard.view`, all `users.*`, `roles.*`, `permissions.*` and `profile.*` permissions (`PermissionRegistry::lockedPermissions`).
- `organizations.create` and `organizations.deactivate` belong to Super Admin only.
- System roles are shared, so a change applies to every organization.

## Adding a permission for a new module

Add it to `PermissionRegistry::groups()`, and to the default roles that should have it. Super Admin can use it at once. The database row is created when `RolePermissionSeeder` runs, or when a Super Admin first saves a role's permissions. Existing default roles receive only the new permission. Changes an administrator made earlier are kept.

| Role | Scope | Summary |
| --- | --- | --- |
| **Super Admin** | `platform` | Full platform-wide access across all organizations. |
| **Organization Admin** | `organization` | Full administrative access within assigned organization (excludes `organizations.create` and `organizations.deactivate`). |
| **Sales Manager** | `organization` | Dashboard, profile, `users.view`, `settings.view`. |
| **Sales Executive** | `organization` | Dashboard and personal profile access. |
| **Project Manager** | `organization` | Dashboard, profile, `users.view`. |
| **Accountant** | `organization` | Dashboard, profile, `settings.view`. |
| **Support Executive** | `organization` | Dashboard and personal profile access. |
| **Viewer** | `organization` | Read-only dashboard and personal profile access. |

## Phase 1 Permissions (22 Total)

| Module | Permission | Description | Platform Only |
| --- | --- | --- | --- |
| `dashboard` | `dashboard.view` | View dashboard summary & recent activity | No |
| `organizations` | `organizations.view` | View organizations | No |
| `organizations` | `organizations.create` | Create organizations | Yes |
| `organizations` | `organizations.update` | Edit organization profile | No |
| `organizations` | `organizations.deactivate` | Activate/deactivate organizations | Yes |
| `users` | `users.view` | View user list and details | No |
| `users` | `users.create` | Create and invite users | No |
| `users` | `users.update` | Edit user details | No |
| `users` | `users.deactivate` | Activate/deactivate users | No |
| `users` | `users.assign_roles` | Assign roles to users | No |
| `roles` | `roles.view` | View roles | No |
| `roles` | `roles.create` | Create custom roles | No |
| `roles` | `roles.update` | Update custom roles | No |
| `roles` | `roles.delete` | Delete unassigned custom roles | No |
| `permissions` | `permissions.view` | View available permissions | No |
| `permissions` | `permissions.assign` | Assign permissions to roles | No |
| `settings` | `settings.view` | View organization settings | No |
| `settings` | `settings.update` | Update settings and logo | No |
| `audit_logs` | `audit_logs.view` | View immutable audit logs | No |
| `profile` | `profile.view` | View own profile | No |
| `profile` | `profile.update` | Update own profile and avatar | No |
| `profile` | `profile.change_password` | Change own password | No |

## Privilege Escalation Safeguards

- Non-Super Admins cannot assign `Super Admin` or platform-only permissions.
- Administrators cannot grant permissions beyond their own granted privileges.
- Roles currently assigned to one or more users cannot be deleted (`409 Conflict`).
- The final active `Super Admin` globally and final active `Organization Admin` per organization cannot be deactivated or stripped of their admin role (`409 Conflict`).
- Users cannot deactivate themselves (`409 Conflict`).
