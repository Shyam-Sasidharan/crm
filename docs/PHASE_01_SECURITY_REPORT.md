# Phase 1 security report

## Verified controls

- Sanctum cookie/CSRF authentication with stateful localhost domains.
- Rate-limited login and generic invalid-login response.
- Inactive users are rejected by login and active middleware.
- Organization scoping and cross-organization denial are tested.
- Role assignment and critical Super Admin permissions require authorization.
- Final organization admin/Super Admin cannot be silently removed or deactivated.
- Audit records are immutable in the tested API path.
- Passwords are entered through a hidden provisioning prompt; no password is in repository docs.
- Uploads validate type, dimensions, and 5 MB size; SVG is rejected in tests.

## Local-only caveats

The XAMPP root database password is intentionally empty only for local development. Production requires a dedicated database user, secret-managed password, HTTPS, secure cookies, external mail configuration, queue supervision, and backup/restore testing. Concurrent final-admin mutation and a complete WCAG/security penetration review remain outside this local audit.

