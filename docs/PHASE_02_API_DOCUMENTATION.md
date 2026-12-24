# Phase 2 API documentation

Implemented route groups:

- `GET/POST /api/v1/leads`
- `GET/PATCH /api/v1/leads/{lead}`
- `GET /api/v1/leads/dashboard/summary`
- `POST /api/v1/leads/check-duplicates`
- `PATCH /api/v1/leads/{lead}/assignment|status|priority|qualification`
- `POST /api/v1/leads/{lead}/archive|restore`
- `GET/POST /api/v1/leads/{lead}/notes`
- `POST /api/v1/leads/{lead}/contact-outcomes`
- `GET /api/v1/leads/{lead}/history`
- `POST /api/v1/leads/bulk/{assign|status|priority|archive}`
- `GET /api/v1/leads/export` (CSV)
- `GET/POST/PATCH /api/v1/lead-configuration/{sources|statuses|interests|reasons}`

All endpoints use the Phase 1 response envelope, Sanctum authentication, active-user middleware, organization context, permission checks, and audit logging where state changes occur.
