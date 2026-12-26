# Phase 2 API documentation

All addresses start with `/api/v1` and need a signed-in, active user. Answers use the Phase 1 envelope.

| Method and address | Purpose |
|---|---|
| `GET /leads` | List. Filters: `search`, `lead_status_id`, `lead_source_id`, `priority` and the other fields in `LeadFilters`; `sort`, `direction`, `page`, `per_page` up to 100 |
| `POST /leads` | Create. Duplicates answer 409 with `matches`, `restricted_count` and `can_override`. Repeat with `override_duplicate` and `duplicate_override_reason` |
| `GET, PATCH /leads/{id}` | Read and edit. Fields with their own address below are refused with 422 |
| `PATCH /leads/{id}/assignment`, `/status`, `/priority`, `/qualification` | Dedicated changes |
| `POST /leads/{id}/archive`, `/restore` | Archive and restore |
| `GET, POST /leads/{id}/notes`, `PATCH /leads/{id}/notes/{note}` | Notes |
| `POST /leads/{id}/contact-outcomes` | Record an attempt |
| `GET /leads/{id}/history` | Status, assignment, contact and audit history |
| `POST /leads/check-duplicates` | Check before saving |
| `GET /leads/assignable-users` | People a lead can be given to |
| `GET /leads/dashboard/summary?from=&to=` | Dashboard |
| `POST /leads/bulk/{assign, status, priority, archive}` | `lead_ids`, or `select_all` with `filters`. At most 1,000 leads |
| `GET /leads/export?format=csv or xlsx` | List filters, or `ids[]` |
| `POST /leads/import/preview`, `/validate`, `/confirm` | Import steps |
| `GET /leads/import`, `/leads/import/{batch}/errors`, `/leads/import/template/{csv, xlsx}` | History, problems (`format=csv` to download), templates |
| `GET /lead-configuration/{sources, statuses, interests, reasons}` | Lists. `POST` adds, `PATCH .../{id}` edits |

Answers to expect: 403 without permission or access, 404 for another organization, 409 for a duplicate, an archived lead or an already processed import, 410 when the upload is gone, 422 for invalid data.
