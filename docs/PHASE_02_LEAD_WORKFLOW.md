# Phase 2 lead workflow

1. Capture a lead with source, contact information, and optional initial note.
2. Normalize email and international phone values and generate an organization-scoped lead number.
3. Check possible duplicates before an override-capable user proceeds.
4. Assign only to an active user in the same organization.
5. Record status changes in `lead_status_history`; disqualification requires a reason.
6. Record actual contact outcomes and update contact timestamps only from that endpoint.
7. Update qualification, priority, requirements, and notes through dedicated permissions.
8. Archive instead of deleting; restoration preserves history and audit records.
