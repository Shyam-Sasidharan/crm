# Axentriq CRM - Phase 1

Laravel 12 and React 19 monorepository using MySQL/MariaDB, Sanctum cookie authentication, Spatie Permission, TypeScript, Vite, Tailwind CSS, and reusable UI components.

- backend/: Laravel API, migrations, seeders, authorization, and MySQL integration tests.
- frontend/: React SPA, frontend tests, and Playwright browser workflows.
- docs/: installation, architecture, database, API, security, and verification reports.

Local development uses XAMPP MySQL/MariaDB database crm. The default organization is Axentriq Info Solutions. PostgreSQL and SQLite are not primary application databases.

Follow [the installation guide](docs/INSTALLATION_GUIDE.md) to configure the environment and provision the administrator with a private password. Start backend with `php artisan serve` and frontend with `npm.cmd run dev` in separate terminals. Open http://localhost:5173.

See [the testing guide](docs/TESTING_GUIDE.md) before running tests; isolated MySQL databases are required. Read [the Phase 1 verification report](docs/PHASE_01_REPORT.md) for executed results and remaining manual actions. Phase 2 requires explicit manual approval and has not started.

Documentation: [architecture](docs/PROJECT_ARCHITECTURE.md), [database schema](docs/DATABASE_SCHEMA.md), [API](docs/API_DOCUMENTATION.md), [OpenAPI route catalog](docs/openapi.json), [authentication](docs/AUTHENTICATION_GUIDE.md), [roles](docs/ROLES_AND_PERMISSIONS.md), [security](docs/SECURITY_GUIDELINES.md).
