# Phase 1 verification report

Date: 24 December 2026. Status: implementation verified within the automated coverage below; manual approval and production-only checks remain pending. Phase 2 has not started.

## Configuration and preserved data

The primary application database is now explicitly MySQL/MariaDB throughout backend/.env, environment templates, database defaults, queue fallbacks, setup scripts, and current documentation. Local values: mysql, 127.0.0.1, port 3306, database crm, root, empty password. The empty root password is permitted only for local XAMPP. Production/staging templates use dedicated users and secure password placeholders. No application secrets are committed.

Verified server: MariaDB 10.4.27. PHP 8.2.4 includes PDO, pdo_mysql, mysqlnd, mbstring, openssl, curl, fileinfo, gd, zip, XML, bcmath, and the standard Laravel extensions. Composer 2.6.6, Node 24.14.0, npm 11.9.0. The installed application remains Laravel 12.78.0, React 19, TypeScript/Vite/Tailwind, Sanctum 4, and Spatie Permission 6. Composer audit reports no advisories and npm audit reports 0 vulnerabilities. No dependencies were added in this MySQL pass.

Read-only legacy inspection found three framework migration rows and ZERO users, reset tokens, sessions, cache records, jobs, job batches, or failed jobs. The SQLite file remains untouched in backend/database/database.sqlite. There were no business records to migrate. No pre-existing application records were deleted and no destructive migration/reset commands were executed.

## Database execution and compatibility

All 11 migrations are applied in crm. Existing ten migrations were already applied; the additive global-role uniqueness migration executed successfully. Clean isolated MySQL test databases also executed the complete schema. Laravel configuration caches were cleared.

Schema review verified unsigned BIGINT identifiers and matching foreign keys, InnoDB, utf8mb4, indexed organization scopes, settings uniqueness, and valid JSON audit payloads. Audit migrations now explicitly use json() rather than jsonb(); the previously deployed MariaDB columns already have equivalent JSON_VALID constraints, so no destructive column conversion was necessary.

The new role uniqueness migration adds stored organization_scope_key=COALESCE(organization_id,0), with a unique index across scope/name/guard. This prevents duplicate global roles despite MySQL treating NULLs as distinct. It checks duplicates before altering the schema and stops for manual reconciliation if needed; it never merges/deletes records.

Current application counts after repeated seeding: 8 roles, 22 permissions, 1 organization, 10 settings, 1 user. Axentriq Info Solutions is active, uses Asia/Kolkata and INR, and has persisted defaults. Shyam (syam82720@gmail.com) is present as the active Super Admin. Seeders were rerun successfully without duplicates or changes to existing settings.

Tables: migrations, organizations, users, password_reset_tokens, sessions, roles, permissions, model_has_roles, model_has_permissions, role_has_permissions, settings, audit_logs, notifications, personal_access_tokens, cache, cache_locks, jobs, job_batches, failed_jobs.

## Fixes and additions

- Changed primary configuration/templates and queue defaults to MySQL; removed automatic SQLite creation from Composer setup.
- Added read-only crm:inspect-legacy-sqlite and repeatable DefaultOrganizationSeeder.
- Added the non-destructive normalized global-role uniqueness migration and a constraint regression test.
- Replaced in-memory SQLite backend tests with MySQL DatabaseTransactions. PHPUnit and TestCase refuse databases other than crm_testing. Migrations run separately; tests roll back fixture writes.
- Added guarded crm:prepare-e2e for crm_e2e_testing with random private fixture credentials and an isolated invitation mailbox. The application database cannot enable that fixture command or mailbox listener.
- Fixed a real authenticated dashboard crash: the shared Button asChild path now supplies one element to Radix Slot. Added a frontend regression test.
- Fixed the role-user relationship under Sanctum: role counts now resolve the explicit CRM User model instead of a provider-less runtime guard.
- Expanded browser checks to authenticated module API loads and overflow at all six widths, plus invitation activation, permission enforcement/updates, deactivation, settings persistence, and audit visibility.
- Verified hidden-password administrator prompting and default-organization seeding in an isolated MySQL test.

## Automated verification

| Check | Result |
| --- | --- |
| Backend PHPUnit on crm_testing | 35 passed; 159 assertions |
| Frontend Vitest | 10 passed across 4 files |
| Frontend production build | Passed with TypeScript project build |
| Composer manifest validation | Valid |
| Application migrations | 11 applied; no pending migrations |
| Role/organization/settings seeders | Repeated successfully without duplicates |
| Legacy SQLite inspection | No business records; archive preserved |
| Authenticated mobile smoke | Passed on 360px after integration fixes |
| Invitation/permission lifecycle | Passed on isolated MySQL at 360px |
| Final six-width browser matrix | 24 passed, zero skipped; widths 360, 390, 768, 1024, 1440, 1920 |

The production build emits upstream Zod comment-annotation warnings, but succeeds. Frontend tests and production build were executed after the shared Button fix. Backend tests were executed after the MySQL uniqueness migration.

Browser checks use Edge Chromium with a genuine Laravel cookie/CSRF session and MySQL records on isolated ports 8001/5174. No running application APIs are mocked. Login and invitation activation are exercised through frontend forms; role creation, invitation creation, permission changes, settings mutations, deactivation, and audit queries in the lifecycle use HTTP clients sharing the browser session. This does not claim exhaustive coverage of every administrator form.

The existing frontend pages for organizations, users, roles, settings, profile, audit logs, and dashboard are checked against their real endpoints in the authenticated smoke workflow. User and organization isolation, validation, password resets/changes, signed email verification, uploads (including the 5 MB avatar limit and multipart transport), admin retention, dashboard metrics, and audit immutability are covered in backend integration tests.

## Private administrator action

The intended account is Shyam, syam82720@gmail.com, organization Axentriq Info Solutions, Super Admin, active. The account has NOT been created with a generated, default, or chat-supplied password. Run the verified existing provisioning command locally and enter the password at its hidden prompt:

```powershell
cd C:\xampp\htdocs\crm\backend
php artisan crm:create-admin --name="Shyam" --email="syam82720@gmail.com" --organization="Axentriq Info Solutions" --role="Super Admin"
```

The command creates an active verified administrator, links the existing organization, hashes the password, and refuses duplicate emails. Do not pass --password in shell history. This private step is necessary before manually logging into the application.

## Remaining verification limits

- Real SMTP delivery of invitations, verification messages, and resets remains unverified. Automated notification capture is a test mailbox, not external delivery.
- Laravel 13 requires a newer PHP runtime than the installed PHP 8.2.4. The framework/runtime upgrade from the original brief remains outstanding; no system PHP was overwritten.
- Automated overflow/navigation checks are not a full WCAG audit or exhaustive UI form test suite.
- Concurrent final-administrator changes still need a locking review before production certification.
- The OpenAPI file is a route inventory/basic response catalog, not a complete client-generation contract.
- Production deployment, HTTPS, queue operations, backups/restoration, and dedicated production credentials require deployment verification.

## Manual verification

Run `php artisan serve --host=localhost --port=8000` in backend and `npm.cmd run dev` in frontend; open http://localhost:5173 after provisioning the administrator. Configure SMTP privately and start `php artisan queue:work` if using database queues. Run `php artisan storage:link` if images are not reachable.

Test organization edits/status, user invitation/activation/edit/deactivation, custom roles and permission changes, settings persistence after reload, profile/images/password changes, real dashboard totals, and audit visibility. Verify cross-organization access denial and deactivated-session denial. Test keyboard use, dialogs, tables, and forms on mobile and desktop before manual approval.

Commands and isolated-database setup are in INSTALLATION_GUIDE.md and TESTING_GUIDE.md. Never run tests against crm. Preserve business records and use only additive migrations. Phase 2 requires the user's explicit manual approval.

## Repository changes in this pass

Created: backend/app/Console/Commands/InspectLegacySqliteCommand.php, backend/app/Console/Commands/PrepareE2eCommand.php, backend/database/seeders/DefaultOrganizationSeeder.php, backend/database/migrations/2026_12_24_055000_enforce_global_role_uniqueness.php, frontend/src/test/Button.test.tsx, and frontend/e2e/lifecycle.spec.ts.

Modified: backend/.env (private local database configuration), all backend environment templates, config/database.php, config/queue.php, config/crm.php, composer.json, phpunit.xml, tests/TestCase.php, feature tests, database/seeders/DatabaseSeeder.php, the audit JSON migration, app/Models/Role.php, app/Providers/AppServiceProvider.php, frontend/src/components/ui/button.tsx, frontend/e2e/phase1.spec.ts, .gitignore, README.md, and installation/architecture/schema/testing/authentication/security/roadmap/report documentation. No dependencies were installed during this MySQL configuration pass.
