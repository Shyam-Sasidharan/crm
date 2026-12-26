# Installation guide

## Requirements

The local stack is XAMPP, PHP 8.2+, MariaDB/MySQL, Composer, Node.js, and npm. Verified locally: PHP 8.2.4, MariaDB 10.4.27, Composer 2.6.6, Node 24.14.0, npm 11.9.0. Required PHP extensions include PDO, pdo_mysql, mbstring, openssl, curl, fileinfo, gd, zip, xml, bcmath, and intl. Verify with `php -m`. Enable missing extensions in XAMPP php.ini and restart Apache. Laravel 12 remains installed; Laravel 13 requires a newer PHP runtime.

## Local database and environment

The existing phpMyAdmin database is `crm`. Keep backend/.env private:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=crm
DB_USERNAME=root
DB_PASSWORD=
```

An empty root password is for this local installation only. Production and staging must use a dedicated database user, a secure password supplied privately, HTTPS, APP_DEBUG=false, and secure session cookies. Templates are supplied for local, testing, staging, and production. Never overwrite a working .env or commit credentials.

For a new installation, copy backend/.env.example to backend/.env, run `composer install` and `php artisan key:generate`. Set FRONTEND_URL=http://localhost:5173, APP_URL=http://localhost:8000, and matching SANCTUM_STATEFUL_DOMAINS and CORS_ALLOWED_ORIGINS.

## Safe database setup

From backend:

```powershell
php artisan crm:inspect-legacy-sqlite
php artisan config:clear
php artisan migrate
php artisan db:seed
php artisan storage:link
```

The legacy SQLite file is preserved. Read-only inspection found zero business records, so no transfer was required. Do not run migrate:fresh, migrate:refresh, rollback, or database resets against existing data. Back up populated databases before schema changes. Seeders preserve settings and create Axentriq Info Solutions only if missing.

## Private administrator provisioning

```powershell
php artisan crm:create-admin --name="Shyam" --email="syam82720@gmail.com" --organization="Axentriq Info Solutions" --role="Super Admin"
```

Enter the password at the hidden prompt. Do not pass it on the command line or share it in chat. The command creates an active account and refuses duplicate emails. It does not silently change existing passwords or privileges.

## Start development

In backend run `php artisan serve --host=localhost --port=8000`. In frontend, copy .env.example only if .env is absent, run `npm.cmd install`, then `npm.cmd run dev`. Open http://localhost:5173. Start `php artisan queue:work` when using database queues. Use `npm.cmd run build` for a frontend production build. Backend deployments should run config:cache, route:cache, and view:cache after configuring production values.

## Mail

Open Settings, Email / SMTP as a Super Admin and enter the mail server there. Saved settings replace the MAIL_* values. Set FRONTEND_URL to an address that invited people can reach. See EMAIL_DELIVERY.md.

Alternatively, configure MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, and MAIL_FROM_NAME privately. Local mail defaults to the log mailer; do not use that transport for production secrets. Invitations and resets need a working delivery service. Automated tests use a private test mailbox or array mailer and do not prove external delivery.

## Tests

See TESTING_GUIDE.md. Backend tests require a separate `crm_testing` MySQL database with migrations already applied and use transactions. Browser tests use another database, `crm_e2e_testing`, plus ports 8001/5174. Neither suite should run against `crm` or production data. PowerShell users should use npm.cmd/npx.cmd when script execution policy blocks npm.ps1.

## Troubleshooting

- Connection refused: start XAMPP MySQL and confirm port 3306.
- Unknown database: create the selected database in phpMyAdmin first.
- Could not find driver: enable pdo_mysql and verify the CLI uses the expected php.ini with `php --ini`.
- 419/session errors: use localhost consistently; verify Sanctum domains, frontend URL, CORS, and session domain.
- Missing images: run storage:link and confirm public storage permissions. Profile and organization images may be up to 5 MB; approved formats and 4096px maximum dimensions still apply.
- Missing browser executable: install Playwright Chromium or set E2E_BROWSER_CHANNEL=msedge for installed Edge.
- db:show: the application selects the MariaDB-compatible connection-count query and scopes inspection to the selected database. Enable extension=intl in XAMPP php.ini for Laravel number formatting; verify with php -m.
