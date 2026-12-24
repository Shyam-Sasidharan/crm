# Project architecture

The monorepository separates backend/, frontend/, and docs/. The Laravel backend exposes 38 versioned REST API operations under /api/v1 and uses MySQL/MariaDB as its primary database. The React frontend connects through a centralized credentialed API client, uses Sanctum CSRF cookies, and never stores authentication bearer tokens in localStorage.

Backend code follows Laravel conventions: API controllers, Form Requests, API Resources, policies, actions, services, notifications, models, migrations, seeders, and PHPUnit tests. Spatie Permission stores roles and permissions; custom roles are scoped by organization. Explicit Super Admin authorization permits platform administration. Organization users are bound to their own organization; client organization identifiers are validated.

The default organization seeder creates Axentriq Info Solutions and missing regional/application settings without overwriting existing records. Administrator passwords are set through the provisioning command's hidden prompt.

The frontend uses React, strict TypeScript, Vite, Tailwind CSS, reusable Radix/shadcn-style components, React Router, TanStack Query, React Hook Form, Zod, and Lucide. Lazy-loaded pages cover authentication, dashboard, organizations, users, roles, settings, profiles, audit logs, and error states. Query caching is cleared on logout. Backend authorization is authoritative.

Database defaults and queue fallbacks select MySQL. All organization-owned data includes organization_id. InnoDB foreign keys and indexed scopes enforce integrity; a generated normalized role scope closes MySQL's nullable unique-index gap. Audit structured fields use JSON; MariaDB implements these with JSON_VALID constraints.

The preserved SQLite file is an archive, not a live database. Its read-only inspection found no users or business records. No records were transferred or deleted.

Tests are separated from the application: crm_testing for transactional PHPUnit integration tests, crm_e2e_testing for browser fixture workflows. Guards refuse the application database. Browser test servers use ports 8001/5174; development uses 8000/5173. Random fixture credentials and test mailbox captures are stored only under ignored backend/storage/app/testing. The mailbox listener is enabled only in testing on the exact browser-test database; there are no public test endpoints.

Phase 2 modules are not implemented. Production deployment, SMTP delivery, exhaustive accessibility checks, and the framework/runtime upgrade remain separate verification items documented in PHASE_01_REPORT.md.
