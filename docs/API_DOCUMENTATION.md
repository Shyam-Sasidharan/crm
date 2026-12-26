# API Documentation (v1)

Base URL: `{APP_URL}/api/v1`

Authentication uses **Laravel Sanctum cookie-based SPA sessions**. Before state-changing requests (`POST`, `PATCH`, `DELETE`), initialize CSRF protection via:

```http
GET {APP_URL}/sanctum/csrf-cookie
```

Send requests with credentials enabled (`withCredentials: true`) and the `X-XSRF-TOKEN` header.

## Response Standards

### Success
```json
{
  "success": true,
  "message": "Operation completed successfully.",
  "data": {}
}
```

### Paginated
```json
{
  "success": true,
  "message": "Records retrieved successfully.",
  "data": [],
  "meta": {
    "current_page": 1,
    "per_page": 20,
    "total": 42,
    "last_page": 3
  }
}
```

### Validation Error (422)
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "email": ["The email has already been taken."]
  }
}
```

## Endpoints

### Authentication
| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `POST` | `/auth/login` | Public (throttled) | Authenticate user & start session |
| `POST` | `/auth/logout` | Auth | Invalidate session |
| `GET` | `/auth/me` | Auth | Current user, permissions & org settings |
| `POST` | `/auth/forgot-password` | Public (throttled) | Send password reset email |
| `POST` | `/auth/reset-password` | Public (throttled) | Complete password reset |
| `POST` | `/auth/change-password` | Auth (`profile.change_password`) | Change authenticated user's password |
| `POST` | `/auth/email/verification-notification` | Auth (throttled) | Resend verification email |
| `GET` | `/auth/verify-email/{id}/{hash}` | Signed URL | Verify email address |
| `POST` | `/auth/accept-invitation` | Public (throttled) | Activate invited account with password |

### Dashboard
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/dashboard/summary` | `dashboard.view` | Real KPI counts, recent users, optional Super Admin org stats |
| `GET` | `/dashboard/recent-activity` | `dashboard.view` (+ `audit_logs.view`) | Latest 10 audit entries |

### Organizations
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/organizations` | `organizations.view` | Paginated organizations (Super Admin sees all; Org Admin sees own) |
| `POST` | `/organizations` | Super Admin + `organizations.create` | Create organization |
| `GET` | `/organizations/{id}` | `organizations.view` | Retrieve organization |
| `PATCH` | `/organizations/{id}` | `organizations.update` | Update organization |
| `PATCH` | `/organizations/{id}/status` | Super Admin + `organizations.deactivate` | Activate/deactivate organization |

### Users
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/users` | `users.view` | Paginated users (`search`, `role`, `status`, `sort_by`, `sort_dir`) |
| `POST` | `/users` | `users.create` | Create user (invitation or password) |
| `GET` | `/users/{id}` | `users.view` | Retrieve user |
| `PATCH` | `/users/{id}` | `users.update` (+ `users.assign_roles` if roles passed) | Update user |
| `PATCH` | `/users/{id}/status` | `users.deactivate` | Activate/deactivate user |
| `POST` | `/users/{id}/resend-invitation` | `users.update` | Send a new invitation; the earlier link stops working |
| `POST` | `/users/{id}/revoke-invitation` | `users.update` | Revoke the outstanding invitation |
| `POST` | `/users/{id}/resend-verification` | `users.update` | Send a verification email to an active, unconfirmed user |

### Roles & Permissions
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/roles` | `roles.view` | List scoped roles with permissions & user counts |
| `POST` | `/roles` | `roles.create` | Create custom role |
| `GET` | `/roles/{id}` | `roles.view` | Retrieve role |
| `PATCH` | `/roles/{id}` | `roles.update` / `permissions.assign` | Update role & sync permissions |
| `DELETE` | `/roles/{id}` | `roles.delete` | Delete unassigned custom role |
| `GET` | `/permissions` | `permissions.view` / `roles.view` | Grouped module permissions |

### Profile & Settings
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/profile` | `profile.view` | Own profile |
| `PATCH` | `/profile` | `profile.update` | Update own `name` and `phone` only |
| `POST` | `/profile/avatar` | `profile.update` | Upload avatar image (`jpg`, `jpeg`, `png`, `webp`, max 2 MB) |
| `DELETE` | `/profile/avatar` | `profile.update` | Remove avatar |
| `GET` | `/settings` | `settings.view` | Get organization settings |
| `PATCH` | `/settings` | `settings.update` | Update general, regional & preference settings |
| `POST` | `/settings/logo` | `settings.update` | Upload organization logo |
| `DELETE` | `/settings/logo` | `settings.update` | Remove organization logo |
| `GET` | `/settings/mail` | Super Admin | Mail settings (never the password), delivery status, last 10 emails |
| `PUT` | `/settings/mail` | Super Admin | Save mail settings; leave `password` out to keep the saved one |
| `POST` | `/settings/mail/test` | Super Admin | Send a test email to `recipient` |

### Audit Logs (Read-Only)
| Method | Endpoint | Permission | Description |
| --- | --- | --- | --- |
| `GET` | `/audit-logs` | `audit_logs.view` | Paginated audit trail (`search`, `action`, `date_from`, `date_to`) |
| `GET` | `/audit-logs/{id}` | `audit_logs.view` | Retrieve single audit entry |
