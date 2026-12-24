# Phase 1 manual acceptance guide

Run backend from `C:\xampp\htdocs\crm\backend` with `php artisan serve --host=127.0.0.1 --port=8000`, and frontend from `C:\xampp\htdocs\crm\frontend` with `npm.cmd run dev`.

1. Open `http://localhost:5173/login` and sign in as the provisioned Shyam account.
2. Confirm the authenticated shell shows **Axentriq Info Solutions**, not Laravel.
3. Open Dashboard, Users, Roles, Organizations, Settings, Profile, and Audit Logs; confirm each loads and refreshes.
4. Create a test user, resend its invitation, activate it, and verify role/permission restrictions.
5. Change a permitted setting and reload; confirm persistence.
6. Upload a valid avatar up to 5 MB; confirm it displays. Confirm SVG/oversized files are rejected with a clear message.
7. Attempt an unauthorized action and confirm a denied response without data leakage.
8. Test at 360, 768, 1024, and desktop widths for clipping/overflow.
9. Log out, confirm protected routes redirect to login, then log in again.

Record any failure with browser console/network evidence. Do not run `migrate:fresh`, `db:wipe`, or other destructive commands against `crm`.

