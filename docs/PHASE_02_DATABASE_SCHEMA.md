# Phase 2 database schema

Migration: `2026_12_24_070000_create_lead_management_tables.php`

Tables created: `leads`, `lead_sources`, `lead_statuses`, `lead_interests`, `lead_interest_assignments`, `lead_assignments`, `lead_status_history`, `lead_notes`, `lead_disqualification_reasons`, `lead_source_metadata`, `lead_import_batches`, `lead_import_errors`, and `lead_contact_outcomes`.

All tables are organization-scoped, use InnoDB-compatible foreign keys, indexed search/filter columns, UTC timestamps, decimal budget fields, and MariaDB-compatible JSON columns. Lead numbers are generated inside a transaction while locking the organization row and are organization-unique.
