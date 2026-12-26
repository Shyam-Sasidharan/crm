# Live deployment on Hostinger

Live address: https://crm.axentriqinfosolutions.com. The subdomain serves `public_html/crm`, which holds this whole repository. The root `.htaccess` sends every request into `backend/public`, so source code, documents, `.git`, `.env` and `backend/storage` cannot be opened from the web. Never remove either `.htaccess` file.

## What is on the server but not in Git

- `backend/.env`: production settings and secrets. Keep a private copy of `APP_KEY`; without it, the saved SMTP password cannot be read.
- `backend/vendor`: installed with Composer 2.
- `backend/public/index.html` and `backend/public/assets`: the built interface.
- `backend/public/storage`: a link to `backend/storage/app/public`.

## Production settings

Start from `backend/.env.production.example`. This site uses one address for the interface and the API, and has no Redis or S3:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://crm.axentriqinfosolutions.com
FRONTEND_URL=https://crm.axentriqinfosolutions.com
SANCTUM_STATEFUL_DOMAINS=crm.axentriqinfosolutions.com
CORS_ALLOWED_ORIGINS=https://crm.axentriqinfosolutions.com
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
AUTH_PUBLIC_REGISTRATION=false
```

The database is a separate Hostinger database with its own user and a strong password. `MAIL_MAILER=log` means that email is off until a Super Admin saves the mail server under Settings, Email / SMTP.

## Releasing an update

1. Back up the live database (hPanel, Databases, phpMyAdmin, Export) and note the commit that is live.
2. Run `scripts/build-live.ps1` on the PC.
3. Push `main`, then deploy it in hPanel, Advanced, Git.
4. Upload the contents of `frontend/dist-live` into `backend/public`. Upload `assets` first and `index.html` last.
5. On the server, in `public_html/crm/backend`:

```bash
composer2 install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

6. Check that `/up` answers, sign in, and confirm that `/backend/composer.json` and `/.git/HEAD` do not show file contents.

Run `php artisan db:seed --force` on the first release only. Never run `migrate:fresh`, `migrate:refresh`, `db:wipe` or the test suites on the server.

## Going back

Deploy the previous commit, upload the interface built from that commit, and repeat step 5 without `migrate`. If the failed release changed the database, restore the export from step 1.
