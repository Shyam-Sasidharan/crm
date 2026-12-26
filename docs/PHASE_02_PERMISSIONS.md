# Phase 2 permissions

| Permission | Allows |
|---|---|
| `leads.view` | Lead screens, for leads assigned to or created by the person |
| `leads.view_all` | Every lead in the organization, and editing colleagues' notes |
| `leads.create`, `leads.update` | Adding and editing leads |
| `leads.assign` | Assigning, reassigning and unassigning |
| `leads.change_status`, `leads.change_priority`, `leads.qualify` | Status, priority, and score with requirement and budget |
| `leads.notes`, `leads.contact_outcomes` | Notes and contact attempts |
| `leads.archive` | Archiving and restoring |
| `leads.bulk` | Bulk actions, together with the permission for the action itself |
| `leads.import`, `leads.export` | Files |
| `leads.override_duplicates` | Saving a duplicate as a separate lead, with a reason |
| `leads.configuration` | Sources, statuses, interests and reasons |

| Role | Lead permissions |
|---|---|
| Super Admin, Organization Admin, Sales Manager | All 16 |
| Sales Executive | view, create, update, change_priority, notes, contact_outcomes |
| Support Executive, Viewer | view |
| Other roles | None |

Two results of the existing roles, left unchanged for the owner to decide:

- A Sales Executive cannot change the status or qualification of their own leads.
- A Viewer or Support Executive has no `leads.view_all`, so they see only leads assigned to them.

Team visibility is not available because the CRM has no teams yet.
