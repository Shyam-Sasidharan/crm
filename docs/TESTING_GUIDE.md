# Testing guide

All integration tests use isolated MySQL/MariaDB databases. There are no destructive reset commands in the test setup. Existing business data must never be used as a fixture.

## Backend

Create an empty `crm_testing` database in phpMyAdmin. From backend:

```powershell
$env:DB_DATABASE='crm_testing'
$env:CACHE_STORE='array'
php artisan migrate
php artisan test
Remove-Item Env:DB_DATABASE
Remove-Item Env:CACHE_STORE
```

phpunit.xml forces MySQL and crm_testing; Tests/TestCase.php refuses any other database. Feature tests use DatabaseTransactions and roll back their writes. Run migrations before tests, never migrate:fresh. Copy .env.testing.example only for private test configuration; set APP_KEY privately if needed.

## Frontend

```powershell
cd frontend
npm.cmd test
npm.cmd run build
```

Vitest covers form validation, navigation permissions, shared components, and the slotted-button regression. It does not replace full browser tests.

## Browser tests

Create empty `crm_e2e_testing`. In a backend terminal:

```powershell
$env:APP_ENV='testing'
$env:DB_DATABASE='crm_e2e_testing'
$env:APP_URL='http://localhost:8001'
$env:FRONTEND_URL='http://localhost:5174'
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='file'
$env:SESSION_COOKIE='crm_e2e_session'
$env:SANCTUM_STATEFUL_DOMAINS='localhost:5174'
$env:CORS_ALLOWED_ORIGINS='http://localhost:5174'
$env:MAIL_MAILER='array'
php artisan migrate
php artisan crm:prepare-e2e
php artisan serve --host=localhost --port=8001
```

The preparation command refuses other database names/environments and writes random fixture credentials to ignored backend/storage/app/testing. Test-only invitation capture is enabled solely for APP_ENV=testing and crm_e2e_testing; there is no public mailbox endpoint. This is an isolated mailbox fixture, not application logging.

Start frontend in a second terminal with VITE_API_BASE_URL=http://localhost:8001 and `npm.cmd run dev -- --port 5174 --strictPort`. In another frontend terminal:

```powershell
$fixture=Get-Content ../backend/storage/app/testing/e2e.json -Raw | ConvertFrom-Json
$env:E2E_ADMIN_EMAIL=$fixture.email
$env:E2E_ADMIN_PASSWORD=$fixture.password
$env:E2E_BASE_URL='http://localhost:5174'
$env:E2E_BROWSER_CHANNEL='msedge'
npm.cmd run test:e2e
```

Never print the fixture password. Bundled Chromium is supported by omitting the channel after `npx.cmd playwright install chromium`. Widths: 360, 390, 768, 1024, 1440, 1920. Test results, traces, screenshots, and fixture mailboxes remain ignored. Review the report for exact executed coverage and any gaps.
