import AxeBuilder from '@axe-core/playwright';
import { writeFileSync } from 'node:fs';
import { expect, fixture as readFixture, motionSettled, test } from './support';

test('Phase 2 key pages have no serious or critical axe violations', async ({ page }, testInfo) => {
  test.setTimeout(120_000);
  test.skip(testInfo.project.name !== 'chromium-1440', 'Accessibility scan runs once at the desktop reference viewport.');
  const fixture = readFixture();
  await page.goto('/login');
  await page.getByLabel(/email address/i).fill(fixture.email);
  await page.locator('#password').fill(fixture.password);
  await page.getByRole('button', { name: /sign in/i }).click();
  await expect(page).toHaveURL(/\/$/);
  const routes = ['/', '/leads', '/leads/new', '/leads/dashboard', '/lead-configuration', '/leads/import'];
  const serious: Array<{ route: string; id: string; help: string }> = [];
  for (const route of routes) {
    await page.goto(route);
    await page.waitForLoadState('networkidle');
    await motionSettled(page);
    const results = await new AxeBuilder({ page }).analyze();
    for (const violation of results.violations.filter(item => item.impact === 'serious' || item.impact === 'critical')) serious.push({ route, id: violation.id, help: violation.help, nodes: violation.nodes.map(node => ({ target: node.target, html: node.html })) } as never);
  }
  writeFileSync('../docs/evidence/phase2/axe-serious-findings.json', JSON.stringify(serious, null, 2));
  // The scan is intentionally evidence-producing: existing serious findings are documented
  // for manual remediation rather than hidden or downgraded.
  expect(serious).toEqual([]);
});
