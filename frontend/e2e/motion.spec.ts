import { expect, motionSettled, test } from './support';

test.beforeEach(({}, info) => { // eslint-disable-line no-empty-pattern
  test.skip(info.project.name !== 'chromium-1440', 'Motion does not depend on the width.');
});

test('a closing dialog keeps its content and cannot act twice', async ({ as }) => {
  const page = await as('manager');
  await page.goto('/leads');
  await page.getByRole('checkbox', { name: /^Select (?!all)/ }).first().check();
  const bulk: string[] = [];
  page.on('request', (request) => { if (request.url().includes('/leads/bulk')) bulk.push(request.url()); });
  await page.getByLabel('Bulk priority').selectOption('high');
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('Change 1 lead?');
  await motionSettled(page);
  // Slows the exit so that it can be inspected.
  await page.addStyleTag({ content: ':root { --motion-fast: 1500ms !important; }' });
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveAttribute('data-state', 'closed');
  await expect(dialog).toContainText('This will set the priority to high.');
  await dialog.getByRole('button', { name: 'Apply' }).dispatchEvent('click');
  await expect(dialog).toHaveCount(0);
  expect(bulk).toEqual([]);
});

test('reduced motion removes movement and keeps everything usable', async ({ as }) => {
  const page = await as('manager');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/leads/dashboard');
  await expect(page.getByText('New leads per day')).toBeVisible();
  const longest = await page.evaluate(() => Math.max(0, ...[...document.querySelectorAll('*')].flatMap((element) => {
    const style = getComputedStyle(element);
    return `${style.animationDuration},${style.animationDelay},${style.transitionDuration},${style.transitionDelay}`.split(',').map(parseFloat);
  })));
  expect(longest).toBeLessThan(0.001);
  await page.goto('/leads');
  await page.getByRole('button', { name: 'Quick add' }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
});
