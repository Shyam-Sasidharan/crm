import type { Page } from '@playwright/test';
import { expect, test } from './support';
import { readFileSync, existsSync } from 'node:fs';
import { createHash, randomUUID } from 'node:crypto';

const fixturePath = '../backend/storage/app/testing/e2e.json';

async function api(page: Page, method: string, path: string, data?: unknown) {
  const token = (await page.context().cookies('http://localhost:8001')).find((cookie) => cookie.name === 'XSRF-TOKEN')?.value;
  const response = await page.request.fetch(`http://localhost:8001/api/v1${path}`, {
    method, data,
    headers: { Accept: 'application/json', Origin: 'http://localhost:5174',
      'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': decodeURIComponent(token ?? '') },
  });
  return { status: response.status(), body: await response.json() };
}

async function login(page: Page, email: string, password: string) {
  await page.goto('/login');
  await page.getByLabel(/email address/i).fill(email);
  await page.getByLabel(/^password/i).fill(password);
  await page.getByRole('button', { name: /^sign in$/i }).click();
  await expect(page).toHaveURL(/\/$/);
  await expect(page.getByText('Total Users', { exact: true })).toBeVisible();
}

test('invitation, permission changes, deactivation and audit lifecycle on isolated MySQL', async ({ page, browser, baseURL }) => {
  test.setTimeout(120_000);
  test.skip(!existsSync(fixturePath) || baseURL !== 'http://localhost:5174', 'Requires the isolated MySQL browser-test installation.');
  const fixture = JSON.parse(readFileSync(fixturePath, 'utf8'));
  const suffix = randomUUID();
  await login(page, fixture.email, fixture.password);

  const role = await api(page, 'POST', '/roles', {
    name: `Browser Viewer ${suffix}`, organization_id: fixture.organization_id,
    permissions: ['dashboard.view', 'profile.view', 'profile.update', 'profile.change_password'],
  });
  expect(role.status).toBe(201);
  const email = `member-${suffix}@example.test`;
  const member = await api(page, 'POST', '/users', {
    name: 'Browser Invited Member', email, organization_id: fixture.organization_id,
    roles: [role.body.data.name], send_invitation: true,
  });
  expect(member.status).toBe(201);
  const mailbox = `../backend/storage/app/testing/invitation-${createHash('sha256').update(email).digest('hex')}.json`;
  await expect.poll(() => existsSync(mailbox)).toBe(true);
  const invitation = JSON.parse(readFileSync(mailbox, 'utf8'));
  const password = `${randomUUID()}Aa1`;
  const context = await browser.newContext({ baseURL });
  const memberPage = await context.newPage();
  try {
    await memberPage.goto(`/accept-invitation?email=${encodeURIComponent(email)}&token=${invitation.token}`);
    await memberPage.getByLabel(/Create password/i).fill(password, { timeout: 10_000 });
    await memberPage.getByLabel(/Confirm password/i).fill(password, { timeout: 10_000 });
    await memberPage.getByRole('button', { name: 'Activate account', exact: true }).click();
    await expect(memberPage).toHaveURL(/\/login$/);
    await login(memberPage, email, password);
    expect((await api(memberPage, 'GET', '/users')).status).toBe(403);
    await memberPage.goto('/users');
    await expect(memberPage.getByRole('heading', { name: /access denied/i })).toBeVisible();

    const update = await api(page, 'PATCH', `/roles/${role.body.data.id}`, {
      permissions: ['dashboard.view', 'users.view', 'profile.view'],
    });
    expect(update.status).toBe(200);
    expect((await api(memberPage, 'GET', '/users')).status).toBe(200);
    await memberPage.reload();
    await memberPage.goto('/users');
    await expect(memberPage.getByRole('heading', { name: 'User Management', exact: true })).toBeVisible();

    const settings = await api(page, 'PATCH', '/settings', { preferences: { app_display_name: `Test ${suffix}`, theme: 'light', default_pagination_size: 20 } });
    expect(settings.status).toBe(200);
    expect((await api(page, 'GET', '/settings')).body.data.preferences.app_display_name).toBe(`Test ${suffix}`);
    expect((await api(page, 'PATCH', `/users/${member.body.data.id}/status`, { status: 'inactive' })).status).toBe(200);
    expect((await api(memberPage, 'GET', '/auth/me')).status).toBe(403);
    const audit = await api(page, 'GET', '/audit-logs?per_page=100');
    expect(audit.status).toBe(200);
    expect(audit.body.data.some((entry: { subject_id: number }) => Number(entry.subject_id) === member.body.data.id)).toBe(true);
  } finally {
    await context.close();
  }
});
