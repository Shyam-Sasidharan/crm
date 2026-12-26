# Account email

## Two separate states

| State | Column | Changes when |
| --- | --- | --- |
| Account status | `users.status` | Pending on invitation, active when the person accepts it, inactive by an administrator |
| Email verification | `users.email_verified_at` | Set by accepting the invitation or opening a verification link; cleared when an administrator changes the address |

An administrator cannot switch on an account that was never set up. Confirming an address never reactivates an inactive account. An active account whose address is not confirmed can sign in.

## Emails

| Email | Sent when | Link lifetime |
| --- | --- | --- |
| Invitation | A user is invited, reinvited, or a pending user's address changes | 48 hours, one use |
| Verification | An active user's address changes, or an administrator asks for it | 60 minutes |
| Welcome | An administrator creates the account with a password | 48 hours |
| Account active | The invitation is accepted | |
| Password reset | An active user asks for it | 60 minutes, one use |

All share `resources/views/emails/account.blade.php` and its plain-text version.

## Sending

`App\Services\Mail\AccountMailer` sends every account email at once, in the request or just after the response. No queue worker is needed. Results are stored in `email_deliveries`:

- `accepted`: the mail server took the message. It does not prove that it reached the inbox.
- `failed`: the server refused it or could not be reached. The reason is shown in User Management.
- `not_sent`: no mail server is set up (`MAIL_MAILER=log`). Outside tests nothing is written to the log, because it would contain working links.

`App\Services\Mail\MailSettings` uses the server saved under Settings, Email / SMTP when it is switched on, otherwise the `MAIL_*` environment values.

## Security

- Only Super Admins can open or change the settings. One server is shared by every organization.
- The password is encrypted with `APP_KEY`. Changing `APP_KEY` means entering it again.
- The password must be entered again when the host or username changes, so it cannot be sent to another server.
- TLS and SSL check the server's certificate. Unencrypted login is allowed only for a server on the same computer.

## Before real use

1. Apply the migration `2026_12_26_100000_create_mail_tables`. It adds two tables and changes no existing one.
2. Set `FRONTEND_URL` to an address that invited people can reach. With `localhost`, links work only on the computer that runs the CRM.
3. Save the mail server, send a test email, and check the inbox.

## Tests

`tests/Feature/AccountEmailTest.php`, `src/test/email.test.tsx` and `e2e/account-email.spec.ts`. The browser test runs its own SMTP server on this computer, with login. It proves the SMTP conversation and the workflow, not delivery through an outside provider.
