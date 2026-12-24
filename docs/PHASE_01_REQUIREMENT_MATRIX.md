# Phase 1 requirement matrix

| Area | Requirement | Status | Evidence / limitation |
|---|---|---|---|
| Database | MySQL/MariaDB is the primary application database | PASS | `.env`, MariaDB 10.4.27, live `db:show` |
| Database | SQLite legacy data inspected and preserved | PASS | Read-only inventory: framework-only, no business records |
| Database | All migrations applied and MySQL-compatible | PASS | 11/11 migrations; isolated MySQL migration run |
| Database | JSON, indexes, constraints, and foreign keys reviewed | PASS | Migration/schema review and integration tests |
| Database | No destructive migration/reset used | PASS | Command history and guarded test commands |
| Seeders | Roles and permissions seeded idempotently | PASS | 8 roles, 22 permissions, 70 role links |
| Seeders | Default organization exists | PASS | Axentriq Info Solutions, active |
| Admin | Super Admin exists with requested identity | PASS | Shyam / syam82720@gmail.com / active |
| Admin | Password handled privately | PASS | Hidden prompt command; no password stored in report |
| Auth | Login, logout, session, inactive-user rules | PASS | Backend tests and browser smoke |
| Auth | Invitation, verification, reset, password change | PASS | Backend tests and isolated lifecycle browser test |
| RBAC | Role/permission enforcement and org isolation | PASS | Backend RBAC suite and lifecycle test |
| UI | Dashboard, users, roles, organizations, settings, profile, audit routes load | PASS | 24 browser checks and API route inventory |
| UI | Responsive overflow at six required widths | PASS | 24/24 Edge checks |
| Uploads | Avatar/logo multipart transport and validation | PASS | 5 MB avatar limit; backend upload test |
| Branding | Authenticated shell shows organization name dynamically | PASS | `useAuth` derives organization name; Settings control removed |
| API | Frontend communicates with Laravel API | PASS | 38 route inventory; real browser/session requests |
| Tests | Isolated backend database | PASS | `crm_testing`, transaction rollback, guard in TestCase |
| Tests | Isolated browser database | PASS | `crm_e2e_testing`, guarded fixture command |
| Docs | Installation/database/testing/security docs updated | PASS | Updated docs directory |
| Production | SMTP, HTTPS, queues, backups, restore, deployment | NOT TESTED | Requires deployment environment |
| Accessibility | Exhaustive WCAG audit | NOT TESTED | Smoke/overflow only |
| Manual approval | User acceptance of every Phase 1 workflow | BLOCKED | User must perform manual checklist |

