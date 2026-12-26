# Axentriq CRM — Complete Phase 2 ChatGPT Context

This file is the single source of context for understanding the current CRM implementation, verification state, and remaining acceptance work.

## Project

- Repository: `C:\xampp\htdocs\crm`
- Backend: Laravel API in `backend/`
- Frontend: React/Vite/TypeScript in `frontend/`
- Primary database: MySQL/MariaDB database `crm`
- Isolated backend test database: `crm_testing`
- Isolated browser database: `crm_e2e_testing`
- Organization: Axentriq Info Solutions
- Phase 1: implemented and regression-tested
- Phase 2: lead management implemented; manual approval still pending
- Phase 3: not started

## Important data-safety rules

- Never reset, wipe, or destructively migrate the primary `crm` database.
- The real administrator and existing production-like records must remain unchanged.
- Synthetic browser records are created only in `crm_e2e_testing`.
- Test passwords are generated into ignored `backend/storage/app/testing/e2e.json` and are not committed.
- Do not commit `.env`, passwords, cookies, storage state, or authentication tokens.

## Major Phase 2 implementation

### Backend

- Organization-scoped lead schema and migrations.
- Lead sources, statuses, interests, and disqualification reasons.
- Lead CRUD, search, pagination, duplicate detection, assignment, reassignment, status history, qualification, priority, notes, contact outcomes, archive, restore, and audit logging.
- Permission enforcement for all lead operations.
- Organization isolation and assigned-user visibility.
- Bulk assignment, status, priority, and archive endpoints.
- CSV and XLSX import preview/confirmation workflow.
- Duplicate policies: skip, update, and authorized create.
- Import history and failed-row reporting.
- CSV/XLSX export with formula-injection protection.
- Dashboard metrics and staff-performance aggregation.
- Idempotent lead configuration seeding.
- PhpSpreadsheet upgraded to `2.4.8`.

### Frontend

- Lead dashboard, lead list, full lead creation form, details page, import wizard, and configuration pages.
- Details mutations: assignment, status, priority, qualification, requirements, notes, contact outcome, archive.
- URL-synchronized lead filters and browser-refresh persistence.
- Filters currently implemented in the UI: search, priority, status, source, assignee, unassigned, interest level, interest, country, state, city, created date range, budget range, budget currency, archived/active, sorting, and page size.
- Bulk controls: assignment, status, priority, archive, CSV export, XLSX export, selected count, clear selection, select current page.
- Spreadsheet column mapping and duplicate-policy confirmation.
- Configuration editing for names, descriptions, colors, lifecycle category, display order, activation, and system-item protection.
- Organization name is displayed dynamically; the old static “Laravel” label was removed.

## Browser authentication fix

The original browser failure was caused by a stale Vite process using the wrong API base URL. The isolated browser runtime must use:

```text
Frontend: http://localhost:5174
Backend:  http://localhost:8001
API base: http://localhost:8001
Database: crm_e2e_testing
```

The command `php artisan crm:prepare-e2e` now refuses to run unless the environment is testing, the driver is MySQL, and the database is exactly `crm_e2e_testing`. It creates a synthetic organization, administrator, roles, permissions, and temporary credentials. The Playwright tests use those credentials through the real login interface, Sanctum, CSRF, CORS, session cookies, and authorization middleware.

## Latest commits

```text
dfd1f97 Complete isolated Phase 2 browser verification
c33a57b Complete Phase 2 lead workflow UI
877c970 Resolve Phase 2 browser auth and lint verification
6a517e1 Harden Phase 2 spreadsheet workflows
de32833 Add Phase 2 import wizard and dashboard UI
c39ec10 Complete remaining Phase 2 lead workflows
f77e960 Implement Phase 2 lead management foundation
fc7fe98 Implement and verify Phase 1 CRM foundation
```

## Latest automated verification

| Check | Result |
|---|---:|
| Laravel backend suite | 40 passed, 205 assertions |
| Lead-specific backend tests | 5 passed, 33 assertions |
| Frontend Vitest | 10 passed |
| TypeScript | Passed |
| ESLint | 0 errors; 23 non-blocking framework warnings |
| Production build | Passed |
| npm audit | 0 high-severity vulnerabilities |
| Composer audit | No advisories in the verified dependency set |
| Playwright baseline matrix | 24 passed, 0 skipped, 0 failed |
| Playwright viewports | 360, 390, 768, 1024, 1440, 1920px |
| Dedicated Phase 2 lead workflow | 1 passed |
| Latest browser run | 31 passed, 5 intentional accessibility-project skips, 0 failed |
| Axe accessibility scan | Executed; findings recorded, remediation still required |

The dedicated lead browser workflow covers real login, lead creation, qualification, note creation, URL search filtering, row selection, and bulk archive.

## Evidence files

- [Requirement matrix](PHASE_02_REQUIREMENT_MATRIX.md)
- [Test report](PHASE_02_TEST_REPORT.md)
- [Full audit report](PHASE_02_FULL_AUDIT_REPORT.md)
- [Browser authentication root cause](PHASE_02_BROWSER_AUTH_ROOT_CAUSE.md)
- [E2E runbook](PHASE_02_E2E_RUNBOOK.md)
- [Performance report](PHASE_02_PERFORMANCE_REPORT.md)
- [Accessibility report](PHASE_02_ACCESSIBILITY_REPORT.md)
- [Final sign-off](PHASE_02_FINAL_SIGNOFF.md)
- [Lead details screenshot](evidence/phase2/lead-details.png)
- [Lead filters/bulk screenshot](evidence/phase2/lead-list-filters-bulk.png)

## Requirement status

### Verified PASS

- MySQL schema and organization isolation.
- Lead creation, editing API, details actions, search, pagination, duplicate checks.
- Assignment/reassignment and history.
- Qualification, requirements, priority, notes, contact outcomes.
- Archive/restore and audit events.
- Backend bulk operations and frontend bulk controls.
- CSV/XLSX export and import preview/confirmation.
- Generic Meta-compatible field mapping and import confirmation.
- Lead configuration create/edit/toggle UI.
- Phase 1 regression.
- Isolated browser authentication.
- Full baseline Playwright matrix.
- Dedicated lead browser workflow.

### Still not complete or not formally tested

- Synthetic performance benchmarks at 100, 1,000, and 10,000 records.
- Accessibility remediation for the serious axe findings recorded in `evidence/phase2/axe-serious-findings.json`.
- Full browser coverage for every one of the 36 requested Phase 2 scenarios has not been implemented; the baseline matrix, focused lead workflow, and reference-viewport accessibility scan are automated.
- Live Meta synchronization is intentionally out of scope. Only generic Meta-compatible mapping is implemented.
- Manual user acceptance and production approval remain pending.

## Manual acceptance checklist

1. Start XAMPP MySQL/MariaDB.
2. Start Laravel from `backend/` with `php artisan serve --host=127.0.0.1 --port=8000`.
3. Start Vite from `frontend/` with `npm.cmd run dev`.
4. Log in at `http://localhost:5173/login` using the approved administrator account.
5. Verify dashboard and organization name.
6. Create a lead through the full form and quick-add flow.
7. Open the lead details page and test assignment, status, priority, qualification, notes, contact outcome, archive, and restore.
8. Test filters, URL refresh persistence, selection, bulk controls, and exports.
9. Test CSV/XLSX import preview, mapping, duplicate policy, confirmation, history, and errors.
10. Verify configuration pages for sources, statuses, interests, and disqualification reasons.
11. Verify organization isolation with a user from another organization.
12. Approve Phase 2 explicitly only after these manual checks pass.

## Acceptance boundary

Engineering verification is substantially complete, but Phase 2 is not manually approved. Do not begin Phase 3 until the user explicitly approves Phase 2. Do not claim production readiness from this file alone.

## Final defect-closure addendum

The final defect-resolution sprint added explicit accessible labels and state to shared form fields, corrected import controls, navigation overlay semantics, account/avatar accessible names, and contrast. The reference-viewport axe scan now records zero findings in `evidence/phase2/axe-serious-findings.json`. Advanced lead filters are organization-scoped and URL-synchronized. An isolated `crm:benchmark-leads` command is available and refuses to run outside `testing` or against any database other than `crm_e2e_testing`; it rolls back synthetic datasets after measurement. See [PHASE_02_FINAL_DEFECT_CLOSURE.md](PHASE_02_FINAL_DEFECT_CLOSURE.md) for the closure record and remaining manual acceptance boundary.

## Superseded on 26 December 2026

The test counts, remaining work and evidence above are history. For the current state read the [audit report](PHASE_02_FULL_AUDIT_REPORT.md) first. Phase 2 still awaits the owner's explicit approval, and Phase 3 has not started.
