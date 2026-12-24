# Phase 1 test report

## Automated results

| Suite | Result |
|---|---:|
| Backend PHPUnit on `crm_testing` | 35 passed, 159 assertions |
| Frontend Vitest | 10 passed across 4 files |
| TypeScript check | Passed |
| Vite production build | Passed; upstream Zod annotation warnings only |
| Playwright Edge browser matrix | 24 passed, 0 skipped at 360/390/768/1024/1440/1920 px |
| Laravel migrations | 11 applied, no pending migrations |
| Composer validation/audit | Passed; no security vulnerability advisories |
| npm audit | Passed; 0 vulnerabilities |

Backend tests run against MySQL `crm_testing`; browser tests use `crm_e2e_testing`. Neither test database is the primary `crm` database.

## Test limitations

External mail delivery, production queue processing, HTTPS, backup restore, and a complete accessibility audit require environments or human validation not present in this local run.
