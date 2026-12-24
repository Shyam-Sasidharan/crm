import { expect, test } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';

/**
 * End-to-end tests require running backend (with seeded test DB) and frontend servers.
 * Supply E2E_ADMIN_EMAIL and E2E_ADMIN_PASSWORD in your environment before running.
 */
const fixturePath = '../backend/storage/app/testing/e2e.json';
const isolatedFixture = existsSync(fixturePath) ? JSON.parse(readFileSync(fixturePath, 'utf8')) as { email: string; password: string } : null;

test.describe('Phase 1 CRM Core Workflows', () => {
  test.beforeEach(async ({ page }) => {
    // Keep each workflow unauthenticated unless the test explicitly logs in.
    await page.context().clearCookies();
    await page.addInitScript(() => {
      window.localStorage.clear();
      window.sessionStorage.clear();
    });
  });

  test('unauthenticated visitor is redirected to login without horizontal overflow', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { name: /sign in to your account/i })).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    expect(overflow).toBe(false);
  });

  test('login form shows validation errors for empty submit', async ({ page }) => {
    await page.goto('/login');
    await page.getByRole('button', { name: /sign in/i }).click();
    await expect(page.getByText(/valid email/i)).toBeVisible();
    await expect(page.getByText(/password is required/i)).toBeVisible();
  });

  test('authenticated administrator workflow: dashboard, roles, users, audit logs, logout', async ({ page, baseURL }) => {
    test.setTimeout(120_000);
    const isolated = baseURL === 'http://localhost:5174' ? isolatedFixture : null;
    const adminEmail = isolated?.email ?? process.env.E2E_ADMIN_EMAIL;
    const adminPassword = isolated?.password ?? process.env.E2E_ADMIN_PASSWORD;
    test.skip(!adminEmail || !adminPassword, 'Set E2E_ADMIN_EMAIL and E2E_ADMIN_PASSWORD for non-isolated browser acceptance.');

    await page.goto('/login');
    await page.getByLabel(/email address/i).fill(adminEmail!);
    await page.getByLabel(/^password/i).fill(adminPassword!);
    await page.getByRole('button', { name: /sign in/i }).click();

    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByText(/total users/i)).toBeVisible();

    // Navigate to Roles & Permissions
    const openMenu = page.getByRole('button', { name: 'Open navigation menu' });
    if (await openMenu.isVisible()) await openMenu.click();
    await page.getByRole('link', { name: 'Roles & Permissions', exact: true }).click();
    await expect(page).toHaveURL(/\/roles$/);
    await expect(page.getByText('Organization Admin')).toBeVisible();

    // Navigate to Audit Logs
    if (await openMenu.isVisible()) await openMenu.click();
    await page.getByRole('link', { name: 'Audit Logs', exact: true }).click();
    await expect(page).toHaveURL(/\/audit-logs$/);
    await expect(page.getByRole('heading', { name: /audit logs/i })).toBeVisible();

    for (const [path, endpoint] of [['/organizations', '/organizations'], ['/users', '/users'], ['/roles', '/roles'], ['/settings', '/settings'], ['/profile', '/auth/me'], ['/audit-logs', '/audit-logs'], ['/', '/dashboard/summary']]) {
      const response = page.waitForResponse((res) => res.url().includes(`/api/v1${endpoint}`) && res.request().method() === 'GET');
      await page.goto(path);
      expect((await response).status()).toBe(200);
      await expect(page.getByText('Something went wrong', { exact: true })).toHaveCount(0);
      await expect(page.getByRole('heading', { name: 'Unable to load data', exact: true })).toHaveCount(0);
      expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)).toBe(false);
    }

    // Logout
    await page.getByRole('button', { name: /account menu/i }).click();
    await page.getByRole('menuitem', { name: /sign out/i }).click();
    await expect(page).toHaveURL(/\/login$/);
  });
});
