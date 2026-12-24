# Phase 2 isolated browser test runbook

The browser suite must use an isolated MySQL database and an explicitly configured API base URL. Do not point the browser suite at the primary `crm` database.

```powershell
cd C:\xampp\htdocs\crm\backend
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'crm_e2e_testing'
php artisan config:clear
php artisan crm:prepare-e2e
php artisan migrate --database=mysql --force

cd ..\frontend
$env:VITE_API_BASE_URL = 'http://localhost:8001'
$env:E2E_BASE_URL = 'http://localhost:5174'
npm.cmd run dev -- --host localhost --port 5174
```

In a second terminal, start the isolated backend on port `8001`, then run:

```powershell
cd C:\xampp\htdocs\crm\frontend
$env:E2E_BASE_URL = 'http://localhost:5174'
npm.cmd run test:e2e
```

The invitation lifecycle test uses the generated fixture at `backend/storage/app/testing/e2e.json`. The authenticated Phase 1 workflow remains skipped unless `E2E_ADMIN_EMAIL` and `E2E_ADMIN_PASSWORD` are deliberately supplied.
