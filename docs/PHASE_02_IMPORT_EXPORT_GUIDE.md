# Phase 2 import/export guide

CSV export is implemented at `GET /api/v1/leads/export` and is visibility-scoped. It exports only authorized active leads and records an audit event.

The import schema and tracking tables are present for the next increment, but the XLSX/CSV upload preview, mapping, validation, chunking, and confirmation wizard are intentionally not marked complete in this Phase 2 report. Live Meta, Google Sheets, WhatsApp, and webhook integrations are deferred.
