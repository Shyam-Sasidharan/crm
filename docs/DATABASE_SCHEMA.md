# Database Schema

All timestamps are stored consistently in **UTC**. Organization-specific timezones are applied when formatting dates in the frontend.

## Core Tables

### `organizations`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | `BIGINT PK` | Auto-increment |
| `name` | `VARCHAR(255)` | Indexed |
| `slug` | `VARCHAR(255)` | Unique |
| `email` | `VARCHAR(255)` | Nullable, indexed |
| `phone` | `VARCHAR(50)` | Nullable |
| `website` | `VARCHAR(255)` | Nullable |
| `logo_path` | `VARCHAR(255)` | Nullable |
| `address` | `TEXT` | Nullable |
| `city` | `VARCHAR(120)` | Nullable |
| `state` | `VARCHAR(120)` | Nullable |
| `country` | `VARCHAR(100)` | Default `IN` |
| `postal_code` | `VARCHAR(30)` | Nullable |
| `timezone` | `VARCHAR(64)` | Default `Asia/Kolkata` |
| `currency` | `VARCHAR(10)` | Default `INR` |
| `status` | `VARCHAR(30)` | `active` \| `inactive`, indexed |
| `created_at` / `updated_at` | `TIMESTAMP` | UTC |

### `users`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | `BIGINT PK` | Auto-increment |
| `organization_id` | `BIGINT FK` | Nullable (platform Super Admins), references `organizations.id` (`RESTRICT ON DELETE`) |
| `name` | `VARCHAR(255)` | Required |
| `email` | `VARCHAR(255)` | Globally unique |
| `phone` | `VARCHAR(50)` | Nullable, indexed |
| `password` | `VARCHAR(255)` | Bcrypt hash (hidden from API) |
| `avatar_path` | `VARCHAR(255)` | Nullable |
| `status` | `VARCHAR(30)` | `active` \| `inactive` \| `pending`, indexed |
| `invitation_token_hash` | `VARCHAR(64)` | SHA-256 hash only, indexed, hidden from API |
| `invitation_sent_at` | `TIMESTAMP` | Nullable |
| `invitation_expires_at` | `TIMESTAMP` | Nullable |
| `email_verified_at` | `TIMESTAMP` | Nullable |
| `last_login_at` | `TIMESTAMP` | Nullable, indexed |
| `remember_token` | `VARCHAR(100)` | Nullable, hidden from API |
| `created_at` / `updated_at` | `TIMESTAMP` | UTC |

Composite indexes: `(organization_id, status)`, `(organization_id, created_at)`.

### RBAC Tables (Spatie Laravel Permission v6)
- `permissions`: `id`, `name`, `guard_name`, `module`, `description`, timestamps. Unique `(name, guard_name)`.
- `roles`: `id`, `organization_id` (nullable FK cascade), `name`, `guard_name`, `scope` (`platform` \| `organization`), `is_system` (bool), `description`, timestamps. Unique `(organization_id, name, guard_name)`.
- `model_has_roles`, `model_has_permissions`, `role_has_permissions`.

### `mail_settings`
One row for the whole CRM: `enabled`, `provider`, `host`, `port`, `username`, `password` (encrypted with `APP_KEY`, never returned), `encryption` (`tls` \| `ssl` \| `none`), `from_address`, `from_name`, `test_recipient`, `last_tested_at`, `last_test_status`, `last_test_error`, `updated_by`, timestamps.

### `email_deliveries`
One row per account email: `user_id`, `organization_id`, `type`, `recipient`, `status` (`accepted` \| `failed` \| `not_sent`), `error`, `created_at`. Links and tokens are never stored.

### `settings`
| Column | Type | Notes |
| --- | --- | --- |
| `id` | `BIGINT PK` | Auto-increment |
| `organization_id` | `BIGINT FK` | References `organizations.id` (`CASCADE ON DELETE`) |
| `group` | `VARCHAR(64)` | `regional`, `preferences` |
| `key` | `VARCHAR(100)` | Setting key |
| `value` | `TEXT` | Encoded value |
| `type` | `VARCHAR(20)` | `string` \| `integer` \| `boolean` \| `json` |
| `created_at` / `updated_at` | `TIMESTAMP` | UTC |

Unique constraint: `(organization_id, group, key)`.

### `audit_logs` (Immutable)
| Column | Type | Notes |
| --- | --- | --- |
| `id` | `BIGINT PK` | Auto-increment |
| `organization_id` | `BIGINT FK` | Nullable (`NULL ON DELETE`) |
| `user_id` | `BIGINT FK` | Nullable (`NULL ON DELETE`) |
| `action` | `VARCHAR(100)` | Indexed action key |
| `subject_type` | `VARCHAR(150)` | Nullable morph class |
| `subject_id` | `BIGINT` | Nullable |
| `old_values` | `JSON` | Nullable, sanitized |
| `new_values` | `JSON` | Nullable, sanitized |
| `ip_address` | `VARCHAR(45)` | IPv4/IPv6 |
| `user_agent` | `TEXT` | Truncated to 1000 chars |
| `created_at` | `TIMESTAMP` | UTC, indexed |

Composite indexes: `(organization_id, created_at)`, `(subject_type, subject_id)`, `(user_id, created_at)`.

## Framework Tables
- `password_reset_tokens`
- `sessions`
- `cache`, `cache_locks`
- `jobs`, `job_batches`, `failed_jobs`
- `notifications`
- `personal_access_tokens` (published with Sanctum)

## MySQL/MariaDB compatibility verification

The primary database is MySQL/MariaDB. Development uses XAMPP MariaDB 10.4.27, database crm, utf8mb4_unicode_ci, and InnoDB. PostgreSQL and SQLite are not application database targets. The legacy SQLite file is retained solely for read-only archival inspection.

Audit old_values/new_values use Laravel JSON columns. MariaDB represents them as LONGTEXT with JSON_VALID constraints; MySQL uses its native JSON representation. Foreign key column types are unsigned BIGINT, matching referenced identifiers. Migration execution verifies index lengths and foreign key creation on the local server.

roles.organization_scope_key is a stored generated unsigned BIGINT equal to COALESCE(organization_id, 0). The unique index on (organization_scope_key, name, guard_name) closes the NULL-scope duplicate loophole in MySQL. The additive migration checks for duplicate scopes first and stops for manual reconciliation rather than modifying existing rows.

The application database has 11 applied migrations. Its default organization is Axentriq Info Solutions, active, Asia/Kolkata, INR, with ten persisted settings. Seeders use firstOrCreate and preserve existing organizations/settings. Backend tests use crm_testing with transaction rollback; browser tests use crm_e2e_testing. Neither suite resets or writes fixtures into crm.
