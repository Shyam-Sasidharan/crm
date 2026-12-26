import AxeBuilder from '@axe-core/playwright';
import { randomUUID } from 'node:crypto';
import { APP } from './isolation';
import { startSmtp, type ReceivedEmail } from './smtp';
import { api, expect, fixture, login, noOverflow, row, test, unique } from './support';

const password = `${randomUUID()}Aa1`;
const linkIn = (email: ReceivedEmail, path: string) => {
  const url = email.text.match(new RegExp(`: http://localhost:\\d+(${path}\\S+)`))?.[1];
  expect(url, `link to ${path}`).toBeTruthy();
  // The test server may be configured with the address of the normal web app, which tests must never open.
  return `${APP}${url}`;
};

test('email settings, invitation, activation and sign-in over a real SMTP connection', async ({ page, browser }, info) => {
  test.skip(info.project.name !== 'chromium-1440', 'Business scenario runs once.');
  test.setTimeout(240_000);
  const secret = `smtp-${randomUUID()}`;
  const smtp = await startSmtp('sender@example.test', secret);
  const context = await browser.newContext({ baseURL: APP });
  const invitee = await context.newPage();
  const responses: string[] = [];
  page.on('response', async (response) => { if (response.url().includes('/settings/mail')) responses.push(await response.text().catch(() => '')); });

  try {
    await login(page, fixture());
    await page.getByRole('link', { name: 'Email / SMTP' }).click();
    await page.getByLabel('Use these settings to send email').check();
    await page.getByLabel(/Mail provider/).selectOption('custom');
    await page.getByLabel(/SMTP host/).fill('127.0.0.1');
    await page.getByLabel(/Encryption type/).selectOption('none');
    await page.getByLabel(/SMTP port/).fill(String(smtp.port));
    await page.getByLabel('SMTP username').fill('sender@example.test');
    await page.getByLabel('SMTP password').fill('wrong-password');
    await page.getByLabel(/Sender email address/).fill('sender@example.test');
    await page.getByLabel(/Sender display name/).fill('Axentriq Info Solutions');
    await page.getByLabel('Test recipient email address').fill('owner@example.test');
    await page.getByRole('button', { name: 'Save email settings' }).click();
    await expect(page.getByText('Email settings saved.')).toBeVisible();

    // The server refuses the wrong password, and the reason is shown.
    await page.getByRole('button', { name: 'Send Test Email' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'refused the username or password (server code 535)' })).toBeVisible();
    expect(smtp.inbox).toHaveLength(0);

    await page.getByLabel('SMTP password').fill(secret);
    await page.getByRole('button', { name: 'Save email settings' }).click();
    await expect(page.getByText('These settings have not been tested yet.')).toBeVisible();
    await page.getByRole('button', { name: 'Send Test Email' }).click();
    await expect(page.getByText(/accepted the test email/)).toBeVisible();
    await expect.poll(() => smtp.inbox.length).toBe(1);
    expect(smtp.inbox[0]).toMatchObject({ from: 'sender@example.test', to: 'owner@example.test' });
    await expect(page.getByLabel('SMTP password')).toHaveValue('');
    expect(responses.join()).not.toContain(secret);
    await page.screenshot({ path: '../docs/evidence/email/settings-1440.png', fullPage: true });
    expect((await new AxeBuilder({ page }).exclude('[data-sonner-toaster]').analyze()).violations.filter((item) => item.impact === 'serious' || item.impact === 'critical')).toEqual([]);

    // Invite through the screen.
    const name = unique('Invited');
    const email = `invited-${randomUUID()}@example.test`;
    await page.goto('/users');
    await page.getByRole('button', { name: 'Add User' }).click();
    await page.getByLabel(/Full name/).fill(name);
    await page.getByLabel(/Email address/).fill(email);
    await page.getByLabel(/Organization/).selectOption(String(fixture().organization_id));
    await page.getByRole('dialog').getByLabel(/^Role/).selectOption('Viewer');
    await page.getByRole('button', { name: 'Send Invitation' }).click();
    await expect(page.getByText('User created and invitation email sent.')).toBeVisible();
    await page.getByPlaceholder(/Search name/).fill(email);
    await expect(row(page, email)).toContainText('Pending');
    await expect(row(page, email)).toContainText('Not verified');
    await expect.poll(() => smtp.inbox.length).toBe(2);
    const first = linkIn(smtp.inbox[1], '/accept-invitation');

    // Pending accounts cannot sign in, a resend replaces the link, and a revoked link is dead.
    await page.getByRole('button', { name: `Resend invitation to ${name}` }).click();
    await expect.poll(() => smtp.inbox.length).toBe(3);
    const second = linkIn(smtp.inbox[2], '/accept-invitation');
    const activate = async (url: string) => {
      await invitee.goto(url);
      await invitee.getByLabel(/Create password/).fill(password);
      await invitee.getByLabel(/Confirm password/).fill(password);
      await invitee.getByRole('button', { name: 'Activate account' }).click();
    };
    await activate(first);
    await expect(invitee.getByRole('alert')).toContainText('invalid or has already been used or replaced');
    await page.getByRole('button', { name: `Revoke invitation of ${name}` }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Revoke invitation' }).click();
    await expect(row(page, email)).toContainText('Invitation revoked');
    await activate(second);
    await expect(invitee.getByRole('alert')).toContainText('invalid or has already been used or replaced');

    // A refused recipient is shown to the administrator.
    smtp.state.rejectRecipients = true;
    await page.getByRole('button', { name: `Resend invitation to ${name}` }).click();
    await expect(row(page, email)).toContainText('Last email not sent: The mail server rejected the message (server code 550)');
    await page.screenshot({ path: '../docs/evidence/email/users-failed-delivery-1440.png' });
    smtp.state.rejectRecipients = false;
    await page.getByRole('button', { name: `Resend invitation to ${name}` }).click();
    await expect.poll(() => smtp.inbox.length).toBe(4);

    await activate(linkIn(smtp.inbox[3], '/accept-invitation'));
    await expect(invitee).toHaveURL(/\/login$/);
    await expect.poll(() => smtp.inbox.length).toBe(5);
    expect(smtp.inbox[4].text).toContain('Your account is active');
    await page.reload();
    await page.getByPlaceholder(/Search name/).fill(email);
    await expect(row(page, email)).toContainText('Active');
    await expect(row(page, email)).toContainText('Verified');

    // The new person has the Viewer role's access and nothing more.
    await login(invitee, { email, password });
    expect((await api(invitee, 'GET', '/leads')).status).toBe(200);
    expect((await api(invitee, 'GET', '/users')).status).toBe(403);
    expect((await api(invitee, 'GET', '/settings/mail')).status).toBe(403);
    await invitee.goto('/settings/email');
    await expect(invitee).toHaveURL(/\/403$/);

    // An account with a given password confirms its address through the welcome email.
    const direct = `direct-${randomUUID()}@example.test`;
    const created = await api(page, 'POST', '/users', { name: 'Direct Person', email: direct, organization_id: fixture().organization_id, roles: ['Viewer'], send_invitation: false, password, password_confirmation: password });
    expect(created.body.data).toMatchObject({ status: 'active', email_verified_at: null });
    await expect.poll(() => smtp.inbox.length).toBe(6);
    const verify = linkIn(smtp.inbox[5], '/verify-email');
    await invitee.goto(verify);
    await expect(invitee.getByText('Email address confirmed')).toBeVisible();
    await invitee.goto(verify);
    await expect(invitee.getByText('Email address is already verified.')).toBeVisible();
    await invitee.goto(verify.replace(/signature=.{6}/, 'signature=000000'));
    await expect(invitee.getByText('Email address not confirmed')).toBeVisible();
  } finally {
    // Later tests rely on the private test mailbox, so the server is switched off again.
    const saved = (await api(page, 'GET', '/settings/mail')).body.data?.settings;
    if (saved) await api(page, 'PUT', '/settings/mail', { ...saved, username: null, enabled: false });
    await context.close();
    await smtp.stop();
  }
});

test('email settings and user list fit every width', async ({ page }) => {
  await login(page, fixture());
  await page.goto('/settings/email');
  await expect(page.getByRole('button', { name: 'Save email settings' })).toBeVisible();
  await noOverflow(page);
  await page.goto('/users');
  await expect(page.getByRole('columnheader', { name: 'Email' })).toBeVisible();
  await noOverflow(page);
});
