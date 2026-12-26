# Phase 2 requirement matrix

Verified on 26 December 2026 against the working tree that this document is committed with. It replaces an earlier matrix of 17 broad groups, several of which were marked PASS without a test of the screen.

Status: PASS, FAIL, PARTIAL, BLOCKED or NOT TESTED. A requirement with a screen is PASS only when a browser test (B) or an interaction test (U) covers the screen and a backend test (F) covers the rule.

Test sources: **B** = `frontend/e2e/phase2-leads.spec.ts`, `phase2-data.spec.ts` (scenario number S01 to S36), `responsive.spec.ts`, `accessibility.spec.ts`. **F** = `backend/tests/Feature/Lead*Test.php`. **U** = `frontend/src/test/leads.test.tsx`. **P** = `docs/evidence/phase2/benchmark.json`. **C** = parallel-process check, described in the test report.

## Requirements

| ID | Requirement | Implementation | Test | Status | Notes |
|---|---|---|---|---|---|
| D1 | 13 lead tables, same-organization relations, decimal money, history kept | Lead migration, models | F LeadManagementTest, LeadWorkflowTest | PASS | No migration was added in the closure work |
| D2 | Lead number unique per organization, safe when many are saved at once | `LeadService` | F sequential numbers, C | PASS | 60 parallel creations gave 60 different numbers |
| D3 | External platform ID unique, safe when saved at once | `LeadService`, unique index | F, C | PASS | 6 parallel attempts, 1 created |
| D4 | Identifiers and phone numbers kept as text | Reader, writer, import service | F exact text, B S24 S25 | PASS | |
| C1 | Sources: add, edit, order, deactivate, counts | Configuration page and API | B S31, F | PASS | Entries are deactivated, never deleted |
| C2 | Statuses: stage, default, system protection | Same | B S32, F | PASS | |
| C3 | Interests and disqualification reasons | Same | B S33, F | PASS | |
| C4 | Inactive entries stay on old leads, cannot be chosen for new ones | `LeadService` | F inactive source | PASS | |
| C5 | Defaults for each organization, repeatable without overwriting changes | `SeedLeadConfigurationAction` | F new organization | PASS | |
| L1 | Full lead form with every specified field | `LeadFormPage` | B S03, U, F round trip | PASS | |
| L2 | Quick add from the list and the main dashboard | `QuickAddLeadDialog` | B S04, U | PASS | |
| L3 | Editing, with requirements, budget and dates kept | `LeadFormPage` | B S05 S12, F | PASS | |
| L4 | Validation of name, contact, email, phone, currency, budget and dates | `LeadController`, `LeadService` | F invalid leads, B S03 | PASS | |
| L5 | Lead details with every section and action | `LeadDetailsActionsPage` | B S06 to S14, U | PASS | |
| L6 | Contact shortcuts that never count as contact | Details page | U WhatsApp link, F outcomes | PASS | The device's phone and mail apps opening was not tested |
| L7 | Contact outcomes set first and last contacted time | `LeadController` | B S11, F | PASS | Every recorded outcome counts as an attempt |
| L8 | Notes: safe text, author, edited mark, own notes only | `LeadNotesCard`, API | B S14, F, U | PASS | People with `leads.view_all` may edit any note |
| L9 | Priority, interest level, score 0 to 100, requirement | Details page, API | B S12 S13, F | PASS | |
| L10 | Reason needed to disqualify and to reopen | `StatusReasonDialog`, `LeadService` | B S10, F, U | PASS | |
| A1 | Assign, reassign, unassign, with history | Details page, API | B S06 S07, F | PASS | |
| A2 | Only active, eligible people of the organization | `LeadAccess` | F eligible users | PASS | |
| A3 | Previous owner loses access | `LeadAccess` | B S08, F | PASS | A person keeps access to leads they created |
| A4 | Parallel status changes keep one unbroken history | Row lock | C | PASS | 60 parallel changes, no break |
| V1 | Direct address and API access refused | `LeadAccess` | B S09, F | PASS | 403 in the organization, 404 outside it |
| V2 | Organization isolation in list, details, search, bulk, import, export and dashboard | `LeadAccess` | B S35, F every route | PASS | |
| V3 | Team visibility (`view_team`) | None | None | Not applicable | Deferred by the specification: there is no team model |
| S1 | Server-side search on number, name, company, phone, email, city, external ID | `LeadFilters` | F, B S17, U | PASS | |
| S2 | All filters combined, including contacted dates and budget with currency | `LeadFilters`, list page | B S17, F time zone | PASS | |
| S3 | Address keeps filters through reload, back and forward; clear all | List page | B S18, U | PASS | |
| S4 | Sorting, paging, page size, column choice | List page | B S18, U | PASS | |
| S5 | Summary figures on the list | List page | B responsive | PASS | |
| B1 | Bulk assignment, status, priority, archive | `BulkActions`, API | B S19 to S22, F, U | PASS | |
| B2 | Selected, page and all matching are separate choices | List page | B S22, U | PASS | Limit 1,000 leads for each action |
| B3 | Changed, skipped and failed leads reported with reasons | API, dialog | F, U | PASS | |
| R1 | Archive and restore keep history; archived leads leave figures | API, details page | B S30, F | PASS | An archived lead must be restored before any change |
| U1 | Duplicates by phone (three fields), email and external ID | `LeadDuplicateFinder` | B S15, F | PASS | |
| U2 | Duplicates the person may not see are counted, not shown | Same | B S15, F | PASS | |
| U3 | Permitted override with a reason, audited | Same | B S16, F, C | PASS | |
| I1 | CSV and XLSX upload with limits and safe refusal | `LeadSpreadsheetReader` | B S23 S24 S27, F | PASS | 10 MB, 10,000 rows, 100 columns |
| I2 | Preview creates no lead; mapping is reviewable | Import page | B S23, F, U | PASS | |
| I3 | Duplicate policies: skip, update, create | `LeadImportService` | B S26, F | PASS | A blank cell never erases a value |
| I4 | Repeated confirmation cannot import twice | `LeadImportController` | B S26, F | PASS | |
| I5 | History, row problems with file row numbers, problem file | Import page | B S27, F | PASS | |
| I6 | Templates in both formats | API | B S27, F | PASS | |
| I7 | Meta Lead Ads files | `LeadImportService` | B S25, F CSV and XLSX | PASS | Offline files made to the documented format, not a file downloaded from Meta |
| X1 | CSV and XLSX export of selected, filtered or all visible leads | `LeadSpreadsheetWriter` | B S28 S29, F | PASS | Limit 10,000 rows |
| X2 | Formulas in lead data cannot run | Same | B S28, F | PASS | |
| H1 | Lead dashboard figures, breakdowns, trend, date choices | `LeadDashboard`, page | B S34, F known data, U | PASS | |
| H2 | Staff performance with defined figures | Same | B S34, F | PASS | |
| H3 | Main dashboard summary, newest leads and shortcuts for permitted people | `LeadSummaryCard` | B S34, U | PASS | |
| P1 | Server-side permission for every action | Policies in controllers | F, B S09 | PASS | 16 permissions instead of the longer proposed list |
| P2 | Audit of changes, imports and exports | `AuditLogger` | F | PASS | |
| N1 | Measured speed at 100, 1,000 and 10,000 leads | `crm:benchmark-leads` | P | PASS | One user at a time, development computer |
| N2 | No serious or critical axe finding | All lead pages | B accessibility, responsive | PASS | In the tested scope only |
| N3 | Six widths without sideways scrolling | All lead pages | B responsive | PASS | |
| N4 | Keyboard use, focus kept in and returned from dialogs | Dialog component | B keyboard | PASS | |
| N5 | Screen reader check by a person | None | None | NOT TESTED | Needs a person with a screen reader |
| T1 | Browser tests refuse any database except `crm_e2e_testing` | `global-setup.ts`, `IsolatedDatabase` | F, and refusal tried by hand | PASS | |
| T2 | Phase 1 still works | None | B S36, backend suite | PASS | |

**Verified engineering completion: 57 of 58 applicable requirements, 98.3%.** N5 is open. V3 does not apply. This is not owner approval, which is pending, and not production approval.

## The 36 business scenarios

| No. | Scenario | Browser test |
|---|---|---|
| 1 | Administrator sign-in | phase2-leads S01 |
| 2 | Sales executive sign-in | phase2-leads S02 |
| 3, 5 | Full creation and editing | phase2-leads "S03 S05 S12", "S03" |
| 4 | Quick add | phase2-leads S04 |
| 6 to 9 | Assignment, reassignment, visibility, refused access | phase2-leads "S06 S07 S08 S09", "S09" |
| 10 | Status changes with reasons | phase2-leads S10 |
| 11 | Contact outcome | phase2-leads S11 |
| 12, 13 | Requirement, qualification, priority | phase2-leads "S12 S13" |
| 14 | Notes | phase2-leads S14 |
| 15, 16 | Duplicates and override | phase2-leads "S15 S16" |
| 17, 18 | Filters, address, sorting, paging | phase2-leads "S17 S18", "S18" |
| 19 to 22 | Bulk actions | phase2-leads "S19 S20 S21 S22", "S22" |
| 23, 26, 27 | CSV import, policies, replay, history, templates | phase2-data "S23 S26 S27", "S27" |
| 24, 29 | XLSX import and export | phase2-data "S24 S29 S35" |
| 25 | Meta file | phase2-data S25 |
| 28 | CSV export | phase2-data S28 |
| 30 | Archive and restore | phase2-leads S30 |
| 31, 32, 33 | Configuration | phase2-data S31, S32, S33 (two tests) |
| 34 | Dashboards | phase2-data S34 |
| 35 | Organization isolation | phase2-data S35 |
| 36 | Phase 1 regression | phase1.spec.ts, lifecycle.spec.ts |
