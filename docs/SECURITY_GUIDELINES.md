# Security Guidelines

## Implemented Phase 1 Controls

- **Authentication**: Sanctum cookie-based SPA auth with HttpOnly cookies, CSRF validation (`X-XSRF-TOKEN`), session regeneration on login/password change, session invalidation on logout, and immediate denial for deactivated accounts.
- **Passwords**: Minimum 12 characters with mixed case and numbers; Bcrypt hashing (`BCRYPT_ROUNDS=12`); hashes and invitation tokens hidden from API serialization.
- **Rate Limiting**: Throttled login (`5` attempts / `60s` per email+IP), password reset/invitation acceptance (`5` / `5m`), and email verification resend (`6` / `1m`).
- **Authorization & Isolation**: Backend middleware + Laravel Policies/Gates enforce RBAC and `organization_id` isolation on every endpoint; client-supplied `X-Organization-Id` headers are rejected with `403` for non-super-admins.
- **Privilege Escalation Prevention**: `RoleAuthorizationService` and `AdminSafetyGuard` prevent granting higher privileges, modifying system roles, deleting assigned roles, self-deactivation, and final-admin lockout.
- **Mass Assignment Protection**: Explicit `$fillable` allow-lists on all models and validated Form Request payloads. Users can only update `name` and `phone` on `/api/v1/profile`.
- **File Upload Hardening**: Strict image type validation (`jpg`, `jpeg`, `png`, `webp`), max 2 MB, max 4096×4096 dimensions, SVG explicitly blocked (XSS prevention), UUID filenames, old file cleanup.
- **Audit Logging**: Immutable `audit_logs` model (throws `LogicException` on update/delete) with recursive key redaction (`password`, `token`, `secret`, `cookie`, etc.) and rate-limited failed login logging.
- **HTTP Security Headers**: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, and `Strict-Transport-Security` over HTTPS in staging/production.
- **Secrets Management**: `.env` excluded from Git; templates contain safe placeholders only.

## Pre-Production Checklist

1. Set `APP_ENV=production` and `APP_DEBUG=false`.
2. Enforce HTTPS and set `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`.
3. Provision admin accounts exclusively via `php artisan crm:create-admin`.
4. Configure real SMTP credentials and private object storage (`s3`).
5. Switch `QUEUE_CONNECTION=redis` and `CACHE_STORE=redis` with TLS/auth where available.
6. Run `composer audit` and `npm audit` regularly in CI.

## Database deployment configuration

MySQL/MariaDB is the primary database. The empty root password is permitted only for this local XAMPP development installation. Production must use a dedicated application user with a secure privately supplied password, constrained database privileges, private database networking, HTTPS, secure session cookies, and APP_DEBUG=false. Staging/production templates contain placeholders and dedicated usernames; never copy local root credentials to production.

PHPUnit is guarded to the exact crm_testing database and uses transaction rollback. Browser fixtures require APP_ENV=testing and crm_e2e_testing. Private test credentials and invitation captures live only in ignored testing storage, without public retrieval endpoints. The development database crm must not be used for automated fixture workflows. No destructive migration commands are part of the documented setup.
