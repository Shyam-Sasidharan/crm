# Authentication Guide

## Strategy

The application uses **Laravel Sanctum cookie-based SPA authentication** (first-party HttpOnly session cookies + CSRF protection). No authentication tokens are stored in browser `localStorage` or `sessionStorage`.

## Flows

1. **Login**: Frontend fetches `/sanctum/csrf-cookie`, then sends `POST /api/v1/auth/login`. Backend verifies password, checks account & organization status, regenerates session ID, updates `last_login_at`, and records an audit event.
2. **Session Enforcement**: Every protected request passes through `auth:sanctum` and `active` (`EnsureUserIsActive`). Deactivated accounts lose access immediately even with an existing session cookie.
3. **Logout**: `POST /api/v1/auth/logout` logs the event, invalidates the session, regenerates the CSRF token, and the frontend clears its entire TanStack Query cache.
4. **Password Policy**: Minimum 12 characters containing uppercase letters, lowercase letters, and numbers. Confirmed on change/reset/activation.
5. **User Invitation & Activation**: Administrators create invited users (`send_invitation: true`). A 64-character cryptographic token is emailed; only its SHA-256 hash is stored in `users.invitation_token_hash` with a configurable expiration (`48` hours default). See [Account email](EMAIL_DELIVERY.md) for the whole workflow.
6. **Public Self-Registration**: Disabled by default (`AUTH_PUBLIC_REGISTRATION=false`). No public registration route exists.

## Configuration

Key environment variables in `backend/.env`:
- `SESSION_DRIVER=database`
- `SESSION_LIFETIME=120`
- `SESSION_DOMAIN=localhost` (set to `.yourdomain.com` in production)
- `SESSION_SECURE_COOKIE=true` (staging/production)
- `SESSION_HTTP_ONLY=true`
- `SESSION_SAME_SITE=lax`
- `SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173`
- `CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173`

## Local MySQL administrator setup

The default organization is Axentriq Info Solutions. Provision Shyam as an active Super Admin with the existing command and enter the password privately:

```powershell
php artisan crm:create-admin --name="Shyam" --email="syam82720@gmail.com" --organization="Axentriq Info Solutions" --role="Super Admin"
```

The command uses the MySQL connection in the ignored backend/.env. It does not replace existing accounts or passwords. The private prompt is covered by an isolated MySQL integration test. Until this command is run locally, no administrator account has been created for the supplied email.
