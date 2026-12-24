# Phase 1 database verification

## Primary database

MariaDB 10.4.27, host `127.0.0.1`, port `3306`, database `crm`, user `root` (empty password only for local XAMPP). Laravel reports 19 tables, 0.92 MB, and all 11 migrations applied.

Current key rows: organizations 1, users 1, roles 8, permissions 22, settings 10, audit logs 10. The organization is Axentriq Info Solutions; the active user is Shyam (`syam82720@gmail.com`).

## Compatibility

Identifiers and foreign keys use compatible unsigned BIGINT types, tables use InnoDB/utf8mb4, JSON audit payloads use MariaDB-compatible `json()`, and the global-role uniqueness migration avoids nullable-key duplication without merging data.

## Legacy database

`backend/database/database.sqlite` was inspected read-only. It contains framework migration metadata only and no users, business records, sessions, jobs, or reset tokens. It remains preserved.

