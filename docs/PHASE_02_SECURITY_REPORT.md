# Phase 2 security report

Reviewed and tested on 26 December 2026. This was an internal review by the developer of the changes, not an independent penetration test.

| Area | Protection | Evidence |
|---|---|---|
| Organization isolation | One rule (`LeadAccess`) is used by list, details, search, bulk, import, export, duplicates and dashboard. Another organization's lead answers 404. | Backend test of every lead route, browser scenario 35 |
| Assigned-only visibility | People without `leads.view_all` see leads assigned to them or created by them. Others in the same organization get 403. | Scenarios 6 to 9 |
| Permissions | Checked on the server for each action, also inside bulk actions. A general edit refuses status, priority, assignee, score, archive and organization fields. | LeadWorkflowTest |
| Duplicates | Leads the person may not see are only counted. No name, number or ID is returned. | Scenario 15 |
| Notes | Markup is stored and shown as text. | LeadNotesCard test |
| Uploads | Size, row, column and unpacked-size limits. Formulas are read as text and never calculated. Damaged and disguised files are refused. | LeadImportExportTest |
| Stored uploads | Kept outside the web folder, deleted after import. Unconfirmed files older than a day are deleted at the next upload by the organization. | `LeadImportController` |
| Exports | Values that a spreadsheet would run are quoted. Same visibility as the list. Every export is audited. | Scenarios 28, 29 |
| SQL | Values are bound. The few raw fragments contain only fixed column names. | Code review |
| Simultaneous requests | Row locks and unique indexes. Parallel attempts produced no duplicate. | Test report |
| Test-only address | `GET /api/v1/testing/database` is registered only when `APP_ENV=testing`. | IsolatedDatabaseTest |
| Dependencies | `npm audit`: 0 vulnerabilities. `composer audit`: no advisories. | 26 December 2026 |

## Open points

- `APP_ENV` must never be `testing` in production.
- An unconfirmed upload stays on disk until somebody in that organization uploads again. A daily clean-up job is advisable before production.
- `leads.import` shows the import history and rejected rows of the whole organization. Give it only to people who may see all leads.
- An independent security test is still needed before production.
