import AxeBuilder from '@axe-core/playwright';
import type { Page } from '@playwright/test';
import { expect, makeLead, motionSettled, noOverflow, test, unique } from './support';

const PAGES = { list: '/leads?priority=medium&city=', mine: '/leads/mine', unassigned: '/leads/unassigned', archived: '/leads/archived', create: '/leads/new', dashboard: '/leads/dashboard', configuration: '/lead-configuration', import: '/leads/import' };
const settle = async (page: Page) => {
  await page.waitForLoadState('networkidle');
  await expect(page.locator('main h1')).toBeVisible();
};
const violations = async (page: Page) => {
  await motionSettled(page);
  return (await new AxeBuilder({ page }).analyze()).violations.filter((item) => item.impact === 'serious' || item.impact === 'critical')
    .map((item) => ({ page: page.url(), rule: item.id, nodes: item.nodes.map((node) => node.html.slice(0, 200)) }));
};

test('lead screens fit the width, have no serious axe findings and raise no errors', async ({ as }, info) => {
  test.setTimeout(180_000);
  const page = await as('manager');
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
  const lead = await makeLead(page, { display_name: unique('Responsive'), company_name: 'A company with a rather long registered name Private Limited', email: `a-long-synthetic-address-${Date.now()}@example.test` });
  const found = [];
  for (const [name, path] of Object.entries({ ...PAGES, details: `/leads/${lead.id}`, edit: `/leads/${lead.id}/edit` })) {
    await page.goto(path);
    await settle(page);
    await noOverflow(page);
    found.push(...await violations(page));
    if (['list', 'details', 'dashboard', 'create', 'import'].includes(name)) await page.screenshot({ path: `../docs/evidence/phase2/${info.project.name}-${name}.png`, fullPage: true });
  }
  expect(found).toEqual([]);
  expect(errors).toEqual([]);
});

test('dialogs and dark mode have no serious axe findings', async ({ as }, info) => {
  test.skip(!['chromium-390', 'chromium-1440'].includes(info.project.name), 'One phone and one desktop width.');
  test.setTimeout(120_000);
  const page = await as('manager');
  const lead = await makeLead(page);
  const found = [];
  await page.goto('/leads');
  await settle(page);
  await page.getByRole('button', { name: 'Quick add' }).click();
  await noOverflow(page);
  found.push(...await violations(page));
  await page.keyboard.press('Escape');
  await page.goto(`/leads/${lead.id}`);
  await settle(page);
  await page.getByRole('button', { name: 'Archive', exact: true }).click();
  found.push(...await violations(page));
  await page.keyboard.press('Escape');
  await page.evaluate(() => document.documentElement.classList.add('dark'));
  for (const path of [`/leads/${lead.id}`, '/leads', '/leads/dashboard']) {
    await page.goto(path);
    await settle(page);
    await page.evaluate(() => document.documentElement.classList.add('dark'));
    await page.waitForTimeout(300);
    found.push(...await violations(page));
  }
  expect(found).toEqual([]);
});

test('the main lead tasks work with the keyboard alone', async ({ as }, info) => {
  test.skip(info.project.name !== 'chromium-1440', 'Keyboard behaviour does not depend on the width.');
  const page = await as('manager');
  const lead = await makeLead(page);
  await page.goto('/leads');
  await settle(page);
  const quickAdd = page.getByRole('button', { name: 'Quick add' });
  await quickAdd.focus();
  await page.keyboard.press('Enter');
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  for (let index = 0; index < 15; index++) {
    await page.keyboard.press('Tab');
    expect(await dialog.evaluate((element) => element.contains(document.activeElement))).toBe(true);
  }
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
  await expect(quickAdd).toBeFocused();

  await page.getByLabel('Search leads').focus();
  await page.keyboard.type(lead.lead_number);
  await expect(page.getByRole('row')).toHaveCount(2);
  const box = page.getByLabel(`Select ${lead.display_name}`);
  await box.focus();
  await page.keyboard.press('Space');
  await expect(page.getByText('1 selected')).toBeVisible();
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: lead.display_name })).toBeFocused();
  const outline = await page.getByRole('link', { name: lead.display_name }).evaluate((element) => { const style = getComputedStyle(element); return `${style.outlineStyle} ${style.boxShadow}`; });
  expect(outline).not.toBe('none none');
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: lead.display_name })).toBeVisible();
});
