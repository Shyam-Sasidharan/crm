import { expect, test } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';

const fixturePath = '../backend/storage/app/testing/e2e.json';

test.describe('Phase 2 lead workflows on isolated MySQL', () => {
  test('administrator creates, filters, edits, qualifies, notes, and archives a lead', async ({ page, baseURL }) => {
    test.skip(baseURL !== 'http://localhost:5174' || !existsSync(fixturePath), 'Requires the isolated browser installation.');
    test.setTimeout(120_000);
    const fixture = JSON.parse(readFileSync(fixturePath, 'utf8')) as { email: string; password: string };
    await page.goto('/login');
    await page.getByLabel(/email address/i).fill(fixture.email);
    await page.getByLabel(/^password/i).fill(fixture.password);
    await page.getByRole('button', { name: /sign in/i }).click();
    await expect(page).toHaveURL(/\/$/);

    await page.goto('/leads/new');
    const fields = page.getByRole('textbox');
    await fields.nth(0).fill(`Browser Lead ${Date.now()}`);
    await fields.nth(1).fill('Browser Acceptance Company');
    await fields.nth(2).fill(`browser-${Date.now()}@example.test`);
    await fields.nth(3).fill('+919876543210');
    await page.getByRole('combobox').first().selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Create lead', exact: true }).click();
    await expect(page).toHaveURL(/\/leads\/\d+$/);
    await expect(page.getByText('Browser Acceptance Company')).toBeVisible();

    const note = page.getByPlaceholder('Add an internal note');
    await expect(note).toBeVisible();
    await note.click();
    await note.pressSequentially('Browser acceptance note');
    await expect(note).toHaveValue('Browser acceptance note');
    await page.getByRole('button', { name: 'Add note' }).click();
    await expect(page.getByText('Browser acceptance note')).toBeVisible();
    await page.screenshot({ path: '../docs/evidence/phase2/lead-details.png', fullPage: true });

    await page.getByLabel('Score (0–100)').fill('85');
    await page.getByLabel('Requirements').fill('Phase 2 browser requirement');
    await page.getByRole('button', { name: 'Save qualification' }).click();

    await page.goto('/leads');
    await page.getByPlaceholder(/Search name, email, phone, company/i).fill('Browser Acceptance Company');
    await expect(page).toHaveURL(/search=Browser\+Acceptance\+Company|search=Browser%20Acceptance%20Company/);
    await expect(page.getByRole('cell', { name: 'Browser Acceptance Company' }).first()).toBeVisible();
    await page.locator('tr').filter({ hasText: 'Browser Acceptance Company' }).first().getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Archive' }).click();
    await expect(page.getByText('1 selected')).toHaveCount(0);
    await page.screenshot({ path: '../docs/evidence/phase2/lead-list-filters-bulk.png', fullPage: true });
  });
});
