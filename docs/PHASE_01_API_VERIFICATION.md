# Phase 1 API verification

Laravel reports 38 `/api/v1` routes. They are grouped as follows:

- Authentication: login, logout, me, invitations, verification, reset, change password.
- Dashboard: summary and recent activity.
- Organizations: list, create, show, update, status.
- Users: list, create, show, update, invitation resend, status.
- Roles/permissions: role CRUD and permission list.
- Settings/profile: settings CRUD, logo upload/delete, profile CRUD, avatar upload/delete.
- Audit: list and detail.

Backend feature tests exercise authentication, organization/user/role/settings/profile/dashboard/audit behavior. Browser checks load the authenticated modules through the real Laravel API and execute an isolated invitation/permission/settings/deactivation lifecycle. No API mocks are used for those checks. OpenAPI remains a route/response catalog rather than a complete generated contract.

