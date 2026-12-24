# Phase 2 browser authentication root-cause report

## Finding

The Laravel session and CSRF flow were healthy. Direct requests to the isolated MySQL installation returned `200` for both `POST /api/v1/auth/login` and `GET /api/v1/auth/me`, with the expected `XSRF-TOKEN` and session cookies.

The Playwright lifecycle failure was caused by the Vite process used by the browser suite being started with a stale/default API base URL. The browser was served from port `5174`, while the frontend bundle was still targeting the normal development API on port `8000` instead of the isolated backend on port `8001`. The login page therefore never completed the intended isolated session flow.

## Reproduction and fix

The isolated test environment uses:

```text
APP_ENV=testing
DB_CONNECTION=mysql
DB_DATABASE=crm_e2e_testing
APP_URL=http://localhost:8001
VITE_API_BASE_URL=http://localhost:8001
E2E_BASE_URL=http://localhost:5174
```

After clearing Laravel configuration and restarting Vite with `VITE_API_BASE_URL=http://localhost:8001`, the previously failing lifecycle test passed:

```text
1 passed (31.4s)
```

The complete Playwright run initially produced 17 passed, 6 skipped (credential-gated Phase 1 workflow), and one intermittent 390px redirect failure. The Phase 1 browser tests now clear cookies and browser storage before each workflow. The final complete run produced 18 passed and 6 intentionally skipped credential-gated tests across all six viewport projects.

## Security boundary

The fix is test-environment configuration only. Production/session security settings were not weakened, and the primary `crm` database was not modified by the browser test run.
