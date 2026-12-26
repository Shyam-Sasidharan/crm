# Phase 2 isolated browser test runbook

The tests write only to `crm_e2e_testing`. They stop before signing in when anything else is found: another address, a server that is not in testing mode, another database, a web app that points to another API, real administrator credentials in the environment, or a missing fixture.

## First time, or after the fixture was deleted

```powershell
cd C:\xampp\htdocs\crm\backend
$env:APP_ENV = 'testing'; $env:DB_CONNECTION = 'mysql'; $env:DB_DATABASE = 'crm_e2e_testing'
php artisan crm:prepare-e2e
```

The command refuses any other database. It creates synthetic people in two organizations and writes their generated passwords to `backend/storage/app/testing/`, which Git ignores. Never print or share that folder.

## Start the two test servers

Use two new terminals, so that these settings never reach your normal servers on 8000 and 5173.

```powershell
cd C:\xampp\htdocs\crm\backend\public
$env:APP_ENV = 'testing'; $env:DB_CONNECTION = 'mysql'; $env:DB_DATABASE = 'crm_e2e_testing'; $env:APP_URL = 'http://localhost:8001'
php -S localhost:8001 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
```

```powershell
cd C:\xampp\htdocs\crm\frontend
$env:VITE_API_BASE_URL = 'http://localhost:8001'
npm.cmd run dev -- --host localhost --port 5174 --strictPort
```

## Run

```powershell
cd C:\xampp\htdocs\crm\frontend
npm.cmd run test:e2e
```

The first line must read `Isolation confirmed: http://localhost:5174 -> http://localhost:8001 -> crm_e2e_testing`.

Business scenarios run once at 1440. Sign-in, Phase 1, the lifecycle test and the lead screens run at all six widths. The other combinations are reported as skipped on purpose.

## Benchmark

Run it on its own, without browser tests, with the backend settings above. It takes a few minutes and leaves no data behind.

```powershell
php artisan crm:benchmark-leads --output=../docs/evidence/phase2/benchmark.json
```
