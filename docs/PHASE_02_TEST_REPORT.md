# Phase 2 test report

Final run on 26 December 2026, after the last change to the application code.

| Check | Result |
|---|---|
| Backend tests, on `crm_testing` | 83 passed, 638 assertions |
| Frontend unit and interaction tests | 33 passed |
| Browser tests, on `crm_e2e_testing` | 62 different tests passed, 154 skipped on purpose. See the note below |
| TypeScript and production build | Passed |
| ESLint | 0 errors, 23 warnings, all about fast refresh in development |
| `npm audit` | 0 vulnerabilities |
| `composer audit` | No advisories |
| `composer validate` | Valid. One warning: PhpSpreadsheet is fixed to an exact version |

The skipped browser tests are deliberate: business scenarios run once at 1440 and are not repeated at the other five widths. All 36 scenarios have a test of their own or share one, as listed in the [requirement matrix](PHASE_02_REQUIREMENT_MATRIX.md). The number of browser tests is not the number of scenarios.

**Note on the browser result.** The complete run gave 61 passed, 1 failed and 154 skipped in 13.8 minutes. The failure was in the test for XLSX export and import: it reused a fixed external ID from an earlier run, and the CRM correctly refused the duplicate. The test now uses a new ID each time. It then passed twice in a row, and its whole file passed again. The application was not changed, and the tests in the other files were not repeated.

## Simultaneous saves

Six separate PHP processes started at the same moment against `crm_e2e_testing`, using the application's own lead service.

| Attempt | Result |
|---|---|
| 60 leads created | 60 created, 60 different lead numbers |
| 6 leads with the same phone number | 1 created, 5 refused as duplicates |
| 6 leads with the same external ID | 1 created, 5 refused as duplicates |
| 60 status changes on one lead | 55 history entries, unbroken from one to the next. The other 5 chose the status the lead already had |

This was a one-time check with a temporary script and is not part of the test suite.

## Database safety

| Database | Before the work | After the work |
|---|---|---|
| `crm` (yours) | 0 leads, 1 user, 1 organization, 20 sources, 13 statuses, 13 audit entries, 13 migrations | The same |
| `crm_testing` | Empty, 13 migrations | Empty, 13 migrations |
| `crm_e2e_testing` | 15 leads | Synthetic records from the tests, kept |

Equal counts are supporting evidence. The main protection is that the browser tests ask the live server which database it uses and stop if it is not `crm_e2e_testing`. This was checked by pointing them at another address, which they refused.
