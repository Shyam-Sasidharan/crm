import type { Download, Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { api, configured, expect, fixture, getLead, makeLead, phone, row, search, test, unique } from './support';

/** Handover scenarios 23 to 29 and 31 to 35. Scenario 36 is phase1.spec.ts and lifecycle.spec.ts. */
test.beforeEach(({}, info) => { // eslint-disable-line no-empty-pattern
  test.skip(info.project.name !== 'chromium-1440', 'Business scenarios run once. responsive.spec.ts covers the other widths.');
  test.setTimeout(90_000);
});

const csv = (rows: string[][]) => rows.map((cells) => cells.map((cell) => `"${cell.replace(/"/g, '""')}"`).join(',')).join('\r\n');
const upload = async (page: Page, name: string, content: string | Buffer) => {
  await page.goto('/leads/import');
  await page.getByLabel('Spreadsheet file').setInputFiles({ name, mimeType: 'application/octet-stream', buffer: Buffer.from(content) });
  await page.getByRole('button', { name: 'Preview file' }).click();
  await expect(page.getByRole('heading', { name: 'Check the file' })).toBeVisible();
};
const importRows = async (page: Page, count: number, result: string) => {
  await page.getByRole('button', { name: `Import ${count} ${count === 1 ? 'row' : 'rows'}` }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Import finished' })).toContainText(result);
};
const download = async (page: Page, name: string): Promise<Download> => {
  const waiting = page.waitForEvent('download');
  await page.getByRole('button', { name }).first().click();
  return waiting;
};
const text = async (file: Download) => readFileSync(await file.path());

test('S23 S26 S27 CSV import: mapping, invalid rows, duplicate policies, replay protection, history and error file', async ({ as }) => {
  const page = await as('manager');
  const mark = unique('Csv');
  const [first, second] = [phone(), phone()];
  const file = csv([['Full Name', 'Mobile', 'Town', 'Lead Source'], [`${mark} A`, first, 'Kochi', 'Website Enquiry'], [`${mark} B`, second, 'Thrissur', 'Website Enquiry'], ['', phone(), 'Nowhere', ''], [`${mark} C`, '', '', '']]);
  await upload(page, `${mark}.csv`, file);
  await expect(page.getByText('4 rows · 2 valid · 2 invalid · 0 possible duplicates')).toBeVisible();
  await expect(page.getByRole('list', { name: 'Rows with errors' }).getByRole('listitem')).toHaveCount(2);
  await page.getByLabel('Map Town').selectOption('city');
  await expect(page.getByRole('button', { name: 'Import 2 rows' })).toBeDisabled();
  await page.getByRole('button', { name: 'Check again' }).click();
  let batch = 0;
  page.on('response', async (response) => { if (response.url().endsWith('/import/confirm') && response.ok()) batch = (await response.json()).data.batch_id; });
  await importRows(page, 2, '2 added, 0 updated, 0 skipped, 2 failed');
  expect((await api(page, 'POST', '/leads/import/confirm', { batch_id: batch, duplicate_policy: 'create' })).status).toBe(409);
  const problems = (await text(await download(page, 'Download the rows left out'))).toString();
  expect(problems).toContain('Nowhere');
  expect(problems.trim().split('\n')).toHaveLength(3);
  await expect(row(page, `${mark}.csv`)).toContainText('Completed');

  await page.goto('/leads');
  await search(page, mark);
  await expect(page.getByRole('row')).toHaveCount(3);
  await page.getByRole('link', { name: `${mark} A` }).click();
  await expect(page.getByText('Kochi').first()).toBeVisible();
  const id = Number(page.url().split('/').pop());

  const again = csv([['Full Name', 'Mobile', 'City'], [`${mark} A`, first, 'Kannur']]);
  await upload(page, `${mark}-skip.csv`, again);
  await expect(page.getByText(/1 possible duplicates/)).toBeVisible();
  await importRows(page, 1, '0 added, 0 updated, 1 skipped, 0 failed');
  expect((await getLead(page, id)).city).toBe('Kochi');
  await upload(page, `${mark}-update.csv`, again);
  await page.getByLabel('When a lead already exists').selectOption('update');
  await importRows(page, 1, '0 added, 1 updated, 0 skipped, 0 failed');
  expect((await getLead(page, id)).city).toBe('Kannur');
  await upload(page, `${mark}-create.csv`, again);
  await page.getByLabel('When a lead already exists').selectOption('create');
  await importRows(page, 1, '1 added, 0 updated, 0 skipped, 0 failed');
  expect((await api(page, 'GET', `/leads?search=${encodeURIComponent(mark)}`)).body.meta.total).toBe(3);
});

test('S24 S29 S35 an XLSX export holds exactly the filtered leads and imports into another organization unchanged', async ({ as }) => {
  const [manager, outsider] = [await as('manager'), await as('outsider')];
  const company = unique('Sheet');
  const external = `00012345${Date.now()}`; // Leading zeros and 21 digits, new in every run.
  const one = await makeLead(manager, { display_name: `${company} One`, company_name: company, city: 'Kochi', external_source: 'manual', external_lead_id: external });
  await makeLead(manager, { display_name: `${company} Two`, company_name: company, city: 'Kannur' });
  await manager.goto('/leads');
  await search(manager, company);
  const file = await download(manager, 'Export XLSX');
  expect(file.suggestedFilename()).toBe('leads.xlsx');
  const content = await text(file);
  expect(content.subarray(0, 2).toString()).toBe('PK');

  await upload(outsider, 'from-export.xlsx', content);
  await expect(outsider.getByText(/2 rows · 2 valid · 0 invalid/)).toBeVisible();
  await importRows(outsider, 2, '2 added, 0 updated, 0 skipped, 0 failed');
  await outsider.goto('/leads');
  await search(outsider, company);
  await expect(outsider.getByRole('row')).toHaveCount(3);
  const copies = (await api(outsider, 'GET', `/leads?search=${encodeURIComponent(company)}&sort=display_name&direction=asc`)).body.data;
  expect(copies[0]).toMatchObject({ display_name: `${company} One`, phone: one.phone, city: 'Kochi', external_lead_id: external });
  expect(copies.map((lead: { id: number }) => lead.id)).not.toContain(one.id);
  expect((await api(manager, 'GET', `/leads?search=${encodeURIComponent(company)}`)).body.meta.total).toBe(2);
});

test('S25 a Meta Lead Ads file keeps its identifiers and campaign', async ({ as }) => {
  const page = await as('manager');
  const name = unique('Meta');
  const external = `9${Date.now()}77`;
  await upload(page, 'meta.csv', csv([['id', 'created_time', 'ad_id', 'ad_name', 'adset_id', 'adset_name', 'campaign_id', 'campaign_name', 'form_id', 'form_name', 'is_organic', 'platform', 'full_name', 'phone_number'],
    [`l:${external}`, '2026-12-20T10:15:00+05:30', 'ag:120210000000000001', 'Ad One', 'as:120210000000000002', 'Set One', 'c:120210000000000003', 'Festive Offer', 'f:998877', 'Enquiry', 'false', 'fb', name, `p:${phone()}`]]));
  await importRows(page, 1, '1 added');
  await page.goto('/leads');
  await search(page, external);
  await page.getByRole('link', { name }).click();
  await expect(page.getByText(/· Festive Offer/)).toBeVisible();
  await page.getByText("Campaign details").click();
  await expect(page.getByText("120210000000000003", { exact: true })).toBeVisible();
  const lead = await getLead(page, Number(page.url().split('/').pop()));
  expect(lead.external_lead_id).toBe(external);
  expect(lead.source_metadata[0]).toMatchObject({ campaign_id: '120210000000000003', ad_id: '120210000000000001', form_id: '998877' });
});

test('S27 templates download and unusable files are refused', async ({ as }) => {
  const page = await as('manager');
  await page.goto('/leads/import');
  expect((await text(await download(page, 'CSV template'))).toString()).toContain('full_name');
  expect((await text(await download(page, 'XLSX template'))).subarray(0, 2).toString()).toBe('PK');
  await page.getByLabel('Spreadsheet file').setInputFiles({ name: 'fake.xlsx', mimeType: 'application/octet-stream', buffer: Buffer.from('not a workbook') });
  await page.getByRole('button', { name: 'Preview file' }).click();
  await expect(page.locator('[data-sonner-toast]')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Check the file' })).toHaveCount(0);
});

test('S28 CSV export follows the selection and the filters, and cannot run formulas', async ({ as }) => {
  const page = await as('manager');
  const company = unique('Export');
  const formula = await makeLead(page, { display_name: '=HYPERLINK("http://example.test")', company_name: company });
  await makeLead(page, { display_name: `${company} plain`, company_name: company });
  await makeLead(page, { display_name: 'Not exported' });
  await page.goto('/leads');
  await search(page, company);
  const all = (await text(await download(page, 'Export CSV'))).toString();
  expect(all.trim().split('\n')).toHaveLength(3);
  expect(all).toContain(`"'=HYPERLINK(`);
  expect(all).not.toContain('Not exported');
  await page.getByLabel(`Select ${formula.display_name}`).check();
  const selected = (await text(await download(page, 'Export CSV'))).toString();
  expect(selected.trim().split('\n')).toHaveLength(2);
  expect(selected).toContain(formula.lead_number);
  expect(selected).toContain(formula.phone);
});

for (const [scenario, tab, type, item] of [['S31', 'Sources', 'sources', 'source'], ['S33', 'Interests', 'interests', 'interest'], ['S33', 'Disqualification reasons', 'reasons', 'reason']] as const) {
  test(`${scenario} ${tab.toLowerCase()} can be added, renamed and deactivated`, async ({ as }) => {
    const page = await as('manager');
    const name = unique(tab);
    await page.goto('/lead-configuration');
    await page.getByRole('button', { name: tab, exact: true }).click();
    await page.getByLabel(/^Name/).fill(name);
    await page.getByRole('button', { name: `Add ${item}` }).click();
    await page.getByRole('button', { name: `Edit ${name}` }).click();
    await page.getByLabel(/^Name/).fill(`${name} renamed`);
    await page.getByRole('button', { name: 'Save changes' }).click();
    const entry = page.getByRole('listitem').filter({ hasText: `${name} renamed` });
    await expect(entry).toContainText('0 leads');
    const id = await configured(page, type, `${name} renamed`);
    if (type === 'sources') {
      await makeLead(page, { lead_source_id: id });
      await page.reload();
      await expect(entry).toContainText('1 leads');
    }
    await page.getByRole('button', { name: `Deactivate ${name} renamed` }).click();
    await expect(entry).toContainText('Inactive');
    await page.reload();
    await page.getByRole('button', { name: tab, exact: true }).click();
    await expect(entry).toContainText('Inactive');
    if (type === 'sources') {
      await page.goto('/leads/new');
      await expect(page.getByLabel(/^Lead source/).getByRole('option').nth(1)).toBeAttached();
      await expect(page.getByRole('option', { name: new RegExp(name) })).toHaveCount(0);
      expect((await api(page, 'POST', '/leads', { display_name: 'x', phone: phone(), lead_source_id: id })).status).toBe(422);
    }
  });
}

test('S32 statuses: a new one can become the default, and built-in ones are protected', async ({ as }) => {
  const page = await as('outsider'); // its own organization, so changing the default cannot affect other tests
  const name = unique('Status');
  await page.goto('/lead-configuration');
  await page.getByRole('button', { name: 'Statuses', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Edit New', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Deactivate New', exact: true })).toHaveCount(0);
  const original = await configured(page, 'statuses', 'New');
  expect((await api(page, 'PATCH', `/lead-configuration/statuses/${original}`, { is_active: false })).status).toBe(409);
  await page.getByLabel(/^Name/).fill(name);
  await page.getByLabel('Stage').selectOption('open');
  await page.getByRole('button', { name: 'Add status' }).click();
  await page.getByRole('button', { name: `Make ${name} the default` }).click();
  await expect(page.getByRole('listitem').filter({ hasText: name })).toContainText('Default');
  const lead = await makeLead(page);
  expect((await getLead(page, lead.id)).lead_status_id).toBe(await configured(page, 'statuses', name));
  expect((await api(page, 'PATCH', `/lead-configuration/statuses/${original}`, { is_default: true })).status).toBe(200);
});

test('S34 the dashboards show the right figures after known changes', async ({ as }) => {
  const [page, seller] = [await as('manager'), await as('seller')];
  const { people } = fixture();
  type Summary = { metrics: Record<string, number>; staff_performance: Array<Record<string, number>> };
  const read = async (query = '') => (await api(page, 'GET', `/leads/dashboard/summary${query}`)).body.data as Summary;
  const mine = (summary: Summary) => summary.staff_performance.find((person) => person.id === people.seller.id) ?? {};
  const before = await read();
  const lead = await makeLead(page, { assigned_to: people.seller.id });
  await makeLead(page);
  await api(page, 'PATCH', `/leads/${lead.id}/status`, { lead_status_id: await configured(page, 'statuses', 'Qualified') });
  await api(seller, 'POST', `/leads/${lead.id}/contact-outcomes`, { outcome: 'interested' });
  const after = await read();
  const change = (key: string) => after.metrics[key] - before.metrics[key];
  expect({ total: change('total_active'), assigned: change('assigned'), unassigned: change('unassigned'), qualified: change('qualified'), contacted: change('contacted') })
    .toEqual({ total: 2, assigned: 1, unassigned: 1, qualified: 1, contacted: 1 });
  expect(mine(after).currently_assigned - (mine(before).currently_assigned ?? 0)).toBe(1);
  expect(mine(after).contacted - (mine(before).contacted ?? 0)).toBe(1);

  const figure = (label: string) => page.locator('dl > div').filter({ has: page.getByText(label, { exact: true }) }).locator('dd');
  await page.goto('/leads/dashboard');
  await page.getByLabel('Period').selectOption('all');
  await expect(figure('Total active leads')).toHaveText(String(after.metrics.total_active));
  await expect(figure('Qualified')).toHaveText(String(after.metrics.qualified));
  await expect(page.getByRole('row').filter({ hasText: 'Sam Seller' }).getByRole('cell').first()).toHaveText(String(mine(after).currently_assigned));
  await page.getByLabel('Period').selectOption('yesterday');
  await expect(figure('Total active leads')).toHaveText('0');
  await page.getByLabel('Period').selectOption('custom');
  await page.getByLabel('From date').fill('2026-02-02');
  await page.getByLabel('To date').fill('2026-02-01');
  await expect(page.getByRole('alert')).toContainText('must be before');
  await page.goto('/');
  await expect(figure('Active leads')).toHaveText(String(after.metrics.total_active));
});

test('S35 nothing of one organization can be reached from another', async ({ as }) => {
  const [manager, outsider] = [await as('manager'), await as('outsider')];
  const lead = await makeLead(manager, { display_name: unique('Private') });
  const total = (await api(outsider, 'GET', '/leads/dashboard/summary')).body.data.metrics.total_active;
  await outsider.goto(`/leads/${lead.id}`);
  await expect(outsider.getByRole('heading', { name: 'This lead could not be opened' })).toBeVisible();
  await outsider.goto('/leads');
  await search(outsider, lead.display_name);
  await expect(outsider.getByText('No leads match these filters.')).toBeVisible();
  for (const [method, path, body] of [['GET', `/leads/${lead.id}`, undefined], ['PATCH', `/leads/${lead.id}`, { city: 'x' }], ['PATCH', `/leads/${lead.id}/assignment`, { assigned_to: null }], ['GET', `/leads/${lead.id}/notes`, undefined],
    ['GET', `/leads/${lead.id}/history`, undefined], ['POST', `/leads/${lead.id}/archive`, {}]] as const) expect((await api(outsider, method, path, body)).status, `${method} ${path}`).toBe(404);
  const bulk = (await api(outsider, 'POST', '/leads/bulk/archive', { lead_ids: [lead.id] })).body.data;
  expect(bulk).toMatchObject({ affected: 0, failed_count: 1 });
  const exported = (await api(outsider, 'GET', `/leads/export?format=csv&ids[]=${lead.id}`)).body as string;
  expect(exported).not.toContain(lead.display_name);
  const own = await makeLead(outsider);
  expect((await api(outsider, 'PATCH', `/leads/${own.id}/assignment`, { assigned_to: fixture().people.seller.id })).status).toBe(422);
  expect((await api(outsider, 'POST', '/leads/check-duplicates', { phone: lead.phone })).body).toMatchObject({ data: [], meta: { restricted_count: 0 } });
  expect((await api(outsider, 'GET', '/leads/dashboard/summary')).body.data.metrics.total_active).toBe(total + 1);
  expect((await getLead(manager, lead.id)).archived_at).toBeNull();
});
