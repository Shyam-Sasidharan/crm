import type { Page } from '@playwright/test';
import { api, configured, expect, fixture, getLead, login, makeLead, phone, row, search, test, unique } from './support';

/** Handover scenarios 1 to 22 and 30. Each title starts with the scenario numbers it covers. */
test.beforeEach(({}, info) => { // eslint-disable-line no-empty-pattern
  test.skip(info.project.name !== 'chromium-1440', 'Business scenarios run once. responsive.spec.ts covers the other widths.');
  test.setTimeout(90_000);
});
const said = (page: Page, text: string) => expect(page.getByText(text, { exact: true }).last()).toBeVisible();
const statusBox = (page: Page) => page.getByLabel('Status', { exact: true });

test('S01 administrator signs in and sees the lead menu', async ({ page }) => {
  await login(page, fixture());
  await expect(page.getByRole('link', { name: 'All Leads' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Lead Configuration' })).toBeVisible();
});

test('S02 sales executive signs in and sees only the permitted lead menu', async ({ page }) => {
  await login(page, fixture().people.seller);
  await expect(page.getByRole('link', { name: 'My Leads' })).toBeVisible();
  for (const name of ['Unassigned Leads', 'Import Leads', 'Lead Configuration', 'Archived Leads']) await expect(page.getByRole('link', { name })).toHaveCount(0);
  await page.goto('/lead-configuration');
  await expect(page.getByRole('heading', { name: /access denied/i })).toBeVisible();
});

test('S03 S05 S12 a full lead is created, edited and still correct after a reload', async ({ as }) => {
  const page = await as('manager');
  const name = unique('Full Lead');
  await page.goto('/leads/new');
  const fill = (label: string, value: string) => page.getByLabel(label, { exact: true }).fill(value);
  await fill('Name', name);
  await fill('Company', 'Synthetic Traders');
  await fill('Designation', 'Owner');
  await fill('Email', `${name.replace(/ /g, '-').toLowerCase()}@example.test`);
  await fill('Primary phone', phone());
  await fill('City', 'Kochi');
  await fill('State', 'Kerala');
  await fill('Country code', 'in');
  await page.getByLabel(/^Lead source/).selectOption({ label: 'Website Enquiry' });
  await page.getByLabel('Priority').selectOption('high');
  await page.getByLabel('Interest level').selectOption('hot');
  await page.getByRole('group', { name: 'Service interests' }).getByRole('checkbox').first().check();
  await page.getByLabel('Assign to').selectOption({ label: 'Sam Seller' });
  await fill('Requirement summary', 'An online shop with 200 products');
  await fill('Budget minimum', '50000');
  await fill('Budget maximum', '90000');
  await fill('Currency', 'INR');
  await fill('Expected start', '2027-01-10');
  await fill('Expected completion', '2027-03-20');
  await fill('Initial note', 'Met at a trade fair');
  await page.getByRole('button', { name: 'Create lead' }).click();
  await expect(page).toHaveURL(/\/leads\/\d+$/);
  await expect(page.getByRole('heading', { name })).toBeVisible();
  await expect(page.getByText('Met at a trade fair')).toBeVisible();
  const id = Number(page.url().split('/').pop());

  await page.getByRole('link', { name: 'Edit' }).click();
  await expect(page.getByLabel('Name', { exact: true })).toHaveValue(name);
  await expect(page.getByLabel('Expected start')).toHaveValue('2027-01-10');
  await fill('Requirement summary', 'An online shop with 350 products');
  await fill('Budget maximum', '120000');
  await fill('Expected completion', '2027-04-30');
  await page.getByRole('button', { name: 'Save changes' }).click();
  await said(page, 'Lead updated.');
  await page.reload();
  await expect(page.getByLabel('Requirements')).toHaveValue('An online shop with 350 products');
  await expect(page.getByLabel('Assigned to')).toHaveValue(String(fixture().people.seller.id));
  expect(await getLead(page, id)).toMatchObject({
    display_name: name, city: 'Kochi', country_code: 'IN', priority: 'high', interest_level: 'hot', estimated_budget_min: '50000.00', estimated_budget_max: '120000.00',
    budget_currency: 'INR', expected_start_date: expect.stringContaining('2027-01-10'), expected_completion_date: expect.stringContaining('2027-04-30'),
  });
});

test('S03 the server refuses a lead with an unusable phone number, and says so beside the field', async ({ as }) => {
  const page = await as('manager');
  await page.goto('/leads/new');
  await page.getByLabel('Name', { exact: true }).fill(unique('Bad Phone'));
  await expect(page.getByRole('button', { name: 'Create lead' })).toBeDisabled();
  await page.getByLabel('Primary phone').fill('12');
  await page.getByLabel(/^Lead source/).selectOption({ index: 1 });
  await page.getByRole('button', { name: 'Create lead' }).click();
  await expect(page.getByText('Enter a valid phone number.')).toBeVisible();
  await expect(page).toHaveURL(/\/leads\/new$/);
});

test('S04 quick add creates a lead and opens it', async ({ as }) => {
  const page = await as('seller');
  const name = unique('Quick Lead');
  await page.goto('/leads');
  await page.getByRole('button', { name: 'Quick add' }).click();
  const dialog = page.getByRole('dialog', { name: 'Quick add lead' });
  await dialog.getByLabel('Name', { exact: true }).fill(name);
  await dialog.getByLabel('Phone').fill(phone());
  await dialog.getByLabel(/^Lead source/).selectOption({ index: 1 });
  await expect(dialog.getByLabel('Assign to')).toHaveCount(0);
  await dialog.getByRole('button', { name: 'Add lead' }).click();
  await expect(page).toHaveURL(/\/leads\/\d+$/);
  await page.reload();
  await expect(page.getByRole('heading', { name })).toBeVisible();
});

test('S06 S07 S08 S09 assignment, reassignment and unassignment control who can open a lead', async ({ as }) => {
  const [manager, seller, colleague] = [await as('manager'), await as('seller'), await as('colleague')];
  const lead = await makeLead(manager, { display_name: unique('Handover Lead') });
  const { people } = fixture();
  await manager.goto(`/leads/${lead.id}`);
  const assignee = manager.getByLabel('Assigned to');
  await expect(assignee.getByRole('option', { name: 'Sam Seller' })).toBeAttached();
  await expect(assignee.getByRole('option', { name: 'Olive Outsider' })).toHaveCount(0);

  await assignee.selectOption({ label: 'Sam Seller' });
  await said(manager, 'Lead assigned.');
  await seller.goto('/leads/mine');
  await search(seller, lead.display_name);
  await expect(row(seller, lead.display_name)).toHaveCount(1);
  await colleague.goto(`/leads/${lead.id}`);
  await expect(colleague.getByRole('heading', { name: 'This lead could not be opened' })).toBeVisible();

  await assignee.selectOption({ label: 'Chris Colleague' });
  await expect.poll(async () => (await getLead(manager, lead.id)).assigned_to).toBe(people.colleague.id);
  await colleague.reload();
  await expect(colleague.getByRole('heading', { name: lead.display_name })).toBeVisible();
  expect((await api(seller, 'GET', `/leads/${lead.id}`)).status).toBe(403);
  expect((await api(seller, 'POST', `/leads/${lead.id}/notes`, { content: 'x' })).status).toBe(403);
  await seller.reload();
  await expect(seller.getByText('No leads match these filters.')).toBeVisible();

  await assignee.selectOption('');
  await said(manager, 'Lead unassigned.');
  await manager.reload();
  await expect(assignee).toHaveValue('');
  expect((await api(colleague, 'GET', `/leads/${lead.id}`)).status).toBe(403);
  await manager.getByRole('button', { name: 'Assignment' }).click();
  await expect(manager.getByRole('list', { name: 'Assignment history' }).getByRole('listitem')).toHaveCount(3);
});

test('S09 a viewer can neither change leads on screen nor through the API', async ({ as }) => {
  const [manager, viewer] = [await as('manager'), await as('viewer')];
  const lead = await makeLead(manager, { assigned_to: null });
  for (const [method, path, body] of [['POST', '/leads', { display_name: 'x', phone: phone(), lead_source_id: 1 }], ['PATCH', `/leads/${lead.id}`, { city: 'x' }], ['POST', `/leads/${lead.id}/archive`, {}],
    ['POST', '/leads/bulk/archive', { lead_ids: [lead.id] }], ['GET', '/leads/export', undefined], ['GET', '/leads/import', undefined], ['POST', '/lead-configuration/sources', { name: 'x' }]] as const) {
    expect([403, 404], `${method} ${path}`).toContain((await api(viewer, method, path, body)).status);
  }
  await viewer.goto('/leads');
  await expect(viewer.getByRole('heading', { name: 'Leads', exact: true })).toBeVisible();
  await expect(viewer.getByRole('link', { name: 'Create lead' })).toHaveCount(0);
  await viewer.goto('/leads/new');
  await expect(viewer.getByRole('heading', { name: /access denied/i })).toBeVisible();
  expect((await getLead(manager, lead.id)).archived_at).toBeNull();
});

test('S10 disqualifying and reopening a lead both need a reason', async ({ as }) => {
  const page = await as('manager');
  const lead = await makeLead(page);
  const statuses = (await api(page, 'GET', '/lead-configuration/statuses')).body.data as Array<{ id: number; name: string; lifecycle_category: string }>;
  const bad = statuses.find((item) => item.lifecycle_category === 'disqualified')!;
  const good = statuses.find((item) => item.lifecycle_category === 'qualified')!;
  await page.goto(`/leads/${lead.id}`);
  await expect(statusBox(page).getByRole('option', { name: bad.name })).toBeAttached();
  await statusBox(page).selectOption(String(bad.id));
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('button', { name: 'Change status' })).toBeDisabled();
  await dialog.getByLabel(/^Disqualification reason/).selectOption({ index: 1 });
  await dialog.getByLabel('Details').fill('Wrong city');
  await dialog.getByRole('button', { name: 'Change status' }).click();
  await said(page, 'Status changed.');
  await page.reload();
  await expect(statusBox(page)).toHaveValue(String(bad.id));
  await expect(page.getByText('Wrong city').first()).toBeVisible();

  await statusBox(page).selectOption(String(good.id));
  await dialog.getByLabel(/^Reason/).fill('They opened a branch here');
  await dialog.getByRole('button', { name: 'Change status' }).click();
  await expect(page.getByRole('list', { name: 'Status history' })).toContainText('They opened a branch here');
  await page.reload();
  await expect(statusBox(page)).toHaveValue(String(good.id));
  expect(await getLead(page, lead.id)).toMatchObject({ disqualification_reason_id: null });
});

test('S11 a contact attempt is recorded with its time', async ({ as }) => {
  const page = await as('seller');
  const lead = await makeLead(page);
  await page.goto(`/leads/${lead.id}`);
  await expect(page.getByText('Not yet')).toBeVisible();
  await page.getByLabel('Outcome').selectOption({ label: 'Callback requested' });
  await page.getByLabel('Contact notes').fill('Call after five');
  await page.getByRole('button', { name: 'Record contact' }).click();
  await said(page, 'Contact recorded.');
  await page.reload();
  await expect(page.getByText('Not yet')).toHaveCount(0);
  await page.getByRole('group', { name: 'History type' }).getByRole('button', { name: 'Contact' }).click();
  await expect(page.getByRole('list', { name: 'Contact history' })).toContainText('Call after five');
  const saved = await getLead(page, lead.id);
  expect(saved.first_contacted_at).toBe(saved.last_contacted_at);
  expect(Math.abs(Date.now() - Date.parse(saved.last_contacted_at))).toBeLessThan(60_000);
});

test('S12 S13 qualification, requirement and priority are kept, and a score can be cleared', async ({ as }) => {
  const page = await as('manager');
  const lead = await makeLead(page);
  await page.goto(`/leads/${lead.id}`);
  await page.getByLabel('Priority').selectOption('urgent');
  await said(page, 'Priority changed.');
  await page.getByLabel('Score (0–100)').fill('101');
  await expect(page.getByRole('button', { name: 'Save qualification' })).toBeDisabled();
  await page.getByLabel('Score (0–100)').fill('85');
  await page.getByLabel('Interest level').selectOption('hot');
  await page.getByLabel('Decision maker').fill('The owner');
  await page.getByLabel('Requirements').fill('Two landing pages');
  await page.getByRole('button', { name: 'Save qualification' }).click();
  await said(page, 'Qualification saved.');
  await page.reload();
  await expect(page.getByLabel('Priority')).toHaveValue('urgent');
  await expect(page.getByLabel('Score (0–100)')).toHaveValue('85');
  await expect(page.getByLabel('Requirements')).toHaveValue('Two landing pages');
  await page.getByLabel('Score (0–100)').fill('');
  await page.getByRole('button', { name: 'Save qualification' }).click();
  await expect.poll(async () => (await getLead(page, lead.id)).qualification_score).toBeNull();
});

test('S14 notes are added, edited by their author and protected from colleagues', async ({ as }) => {
  const [manager, seller] = [await as('manager'), await as('seller')];
  const lead = await makeLead(manager, { assigned_to: fixture().people.seller.id });
  const note = (await api(manager, 'POST', `/leads/${lead.id}/notes`, { content: 'Manager note' })).body.data;
  await seller.goto(`/leads/${lead.id}`);
  await expect(seller.getByText('Manager note')).toBeVisible();
  await expect(seller.getByRole('button', { name: 'Edit note' })).toHaveCount(0);
  expect((await api(seller, 'PATCH', `/leads/${lead.id}/notes/${note.id}`, { content: 'changed' })).status).toBe(403);
  await seller.getByLabel('New note').fill('<b>First</b> draft');
  await seller.getByRole('button', { name: 'Add note' }).click();
  await said(seller, 'Note added.');
  await seller.getByRole('button', { name: 'Edit note' }).click();
  await seller.getByRole('textbox', { name: 'Edit note' }).fill('Final wording');
  await seller.getByRole('button', { name: 'Save note' }).click();
  await said(seller, 'Note updated.');
  await seller.reload();
  await expect(seller.getByText('Final wording')).toBeVisible();
  await expect(seller.getByText(/· edited/)).toBeVisible();
  await seller.getByRole('button', { name: 'All activity' }).click();
  await expect(seller.getByRole('list', { name: 'All activity history' }).getByText(/Note Updated/i)).toBeVisible();
});

test('S15 S16 duplicates are caught however the number is written, and only a permitted person can keep both', async ({ as }) => {
  const [manager, seller] = [await as('manager'), await as('seller')];
  const existing = await makeLead(manager, { display_name: unique('Original') });
  const national = existing.phone.replace('+91', '0');
  const attempt = async (page: Page, name: string) => {
    await page.goto('/leads/new');
    await page.getByLabel('Name', { exact: true }).fill(name);
    await page.getByLabel('Primary phone').fill(`${national.slice(0, 5)} ${national.slice(5)}`);
    await page.getByLabel(/^Lead source/).selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Create lead' }).click();
    return page.getByRole('dialog', { name: 'Possible duplicate' });
  };
  const restricted = await attempt(seller, unique('Second'));
  await expect(restricted).toContainText('1 matching lead belongs to a colleague');
  await expect(restricted).not.toContainText(existing.display_name);
  await expect(restricted.getByRole('button', { name: 'Save as separate lead' })).toHaveCount(0);
  await restricted.getByRole('button', { name: 'Go back' }).click();
  await expect(seller.getByLabel('Name', { exact: true })).toHaveValue(/^Second/);

  const second = unique('Branch');
  const dialog = await attempt(manager, second);
  await expect(dialog).toContainText(existing.lead_number);
  await dialog.getByLabel(/^Reason for keeping/).fill('Separate branch office');
  await dialog.getByRole('button', { name: 'Save as separate lead' }).click();
  await expect(manager.getByRole('heading', { name: second })).toBeVisible();
  await manager.getByRole('button', { name: 'All activity' }).click();
  await expect(manager.getByRole('list', { name: 'All activity history' }).getByText(/Duplicate/i)).toBeVisible();
});

test('S17 S18 combined filters live in the address and survive reload, back and forward', async ({ as }) => {
  const page = await as('manager');
  const city = unique('City');
  const wanted = await makeLead(page, { city, priority: 'high', state: 'Kerala', interest_level: 'hot', estimated_budget_min: 1000, estimated_budget_max: 5000, budget_currency: 'INR' });
  await makeLead(page, { city, priority: 'low', interest_level: 'cold' });
  await api(page, 'POST', `/leads/${wanted.id}/contact-outcomes`, { outcome: 'interested' });
  await page.goto('/leads');
  await page.getByRole('button', { name: /More filters/ }).click();
  await page.getByLabel('City', { exact: true }).fill(city);
  await expect(page).toHaveURL(/city=/);
  await expect(page.getByRole('row')).toHaveCount(3);
  await page.getByLabel('Filter by priority').selectOption('high');
  await page.getByLabel('Interest level').selectOption('hot');
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
  await page.getByLabel('Last contacted from').fill(today);
  await page.getByLabel('Budget from').fill('2000');
  await expect(page).toHaveURL(/budget_min=2000/);
  await expect(page.getByRole('row')).toHaveCount(2);
  await expect(row(page, wanted.display_name)).toBeVisible();
  const address = page.url();
  await page.reload();
  await expect(page.getByLabel('City', { exact: true })).toHaveValue(city);
  await expect(page.getByRole('row')).toHaveCount(2);
  await page.getByRole('link', { name: wanted.display_name }).click();
  await expect(page).toHaveURL(/\/leads\/\d+$/);
  await page.goBack();
  await expect(page).toHaveURL(address);
  await expect(page.getByRole('row')).toHaveCount(2);
  await page.goForward();
  await expect(page.getByRole('heading', { name: wanted.display_name })).toBeVisible();
  await page.goBack();
  await page.getByRole('button', { name: 'Clear filters' }).click();
  await expect(page).toHaveURL(/\/leads$/);
});

test('S18 sorting, page size and paging', async ({ as }) => {
  const page = await as('manager');
  const company = unique('Paged');
  for (let index = 0; index < 22; index++) await makeLead(page, { display_name: `Person ${String(index).padStart(2, '0')}`, company_name: company, priority: index === 5 ? 'urgent' : 'low' });
  await page.goto('/leads');
  await search(page, company);
  await page.getByLabel('Sort leads').selectOption('display_name.asc');
  await expect(page.getByRole('row').nth(1)).toContainText('Person 00');
  await page.getByRole('button', { name: 'Next page' }).click();
  await expect(page).toHaveURL(/page=2/);
  await expect(page.getByRole('row').nth(1)).toContainText('Person 20');
  await expect(page.getByRole('row')).toHaveCount(3);
  await page.goBack();
  await expect(page.getByRole('row').nth(1)).toContainText('Person 00');
  await page.getByLabel('Leads per page').selectOption('50');
  await expect(page.getByRole('row')).toHaveCount(23);
  await page.getByLabel('Sort leads').selectOption('priority.desc');
  await expect(page.getByRole('row').nth(1)).toContainText('Person 05');
});

test('S19 S20 S21 S22 bulk assignment, status, priority and archive change exactly the chosen leads', async ({ as }) => {
  const page = await as('manager');
  const company = unique('Bulk');
  const leads: Array<Awaited<ReturnType<typeof makeLead>>> = [];
  for (let index = 0; index < 4; index++) leads.push(await makeLead(page, { display_name: `${company} ${index}`, company_name: company }));
  const { seller } = fixture().people;
  const qualified = await configured(page, 'statuses', 'Qualified');
  await page.goto('/leads');
  await search(page, company);
  const pick = async (count: number) => {
    await expect(page.getByRole('region', { name: 'Lead list' })).toHaveAttribute('aria-busy', 'false');
    for (const lead of leads.slice(0, count)) await page.getByLabel(`Select ${lead.display_name}`, { exact: true }).check();
    await expect(page.getByText(`${count} selected`)).toBeVisible();
  };
  const apply = async (count: number) => {
    await page.getByRole('dialog').getByRole('button', { name: 'Apply' }).click();
    await said(page, `${count} leads updated.`);
    await expect(page.getByRole('region', { name: 'Bulk actions' })).toHaveCount(0);
  };
  await pick(2);
  await page.getByLabel('Bulk assignment').selectOption({ label: 'Sam Seller' });
  await apply(2);
  await pick(3);
  await page.getByLabel('Bulk status').selectOption(String(qualified));
  await apply(3);
  await page.getByLabel('Select all leads on this page').check();
  await page.getByLabel('Bulk priority').selectOption('urgent');
  await apply(4);
  const states = await Promise.all(leads.map((lead) => getLead(page, lead.id)));
  expect(states.map((lead) => lead.assigned_to)).toEqual([seller.id, seller.id, null, null]);
  expect(states.map((lead) => lead.lead_status_id === qualified)).toEqual([true, true, true, false]);
  expect(states.every((lead) => lead.priority === 'urgent')).toBe(true);

  await pick(3);
  await page.getByLabel('Bulk status').selectOption(String(qualified));
  await page.getByRole('dialog').getByRole('button', { name: 'Apply' }).click();
  await expect(page.getByRole('dialog', { name: 'Bulk change finished' })).toContainText('0 updated, 3 skipped, 0 failed');
  await page.getByRole('button', { name: 'Close', exact: true }).click();

  await pick(2);
  await page.getByRole('button', { name: 'Archive selected' }).click();
  await apply(2);
  await expect(page.getByRole('row')).toHaveCount(3);
  await page.reload();
  await expect(page.getByRole('row')).toHaveCount(3);
});

test('S22 every lead matching a filter can be changed at once, across pages', async ({ as }) => {
  const page = await as('manager');
  const company = unique('Everyone');
  for (let index = 0; index < 21; index++) await makeLead(page, { company_name: company });
  await page.goto('/leads');
  await search(page, company);
  await page.getByLabel('Select all leads on this page').check();
  await page.getByRole('button', { name: 'Select all 21 matching' }).click();
  await page.getByLabel('Bulk priority').selectOption('high');
  await page.getByRole('dialog').getByRole('button', { name: 'Apply' }).click();
  await said(page, '21 leads updated.');
  expect((await api(page, 'GET', `/leads?search=${encodeURIComponent(company)}&priority=high`)).body.meta.total).toBe(21);
});

test('S30 archive and restore keep the history and the figures right', async ({ as }) => {
  const page = await as('manager');
  const lead = await makeLead(page);
  const active = async () => (await api(page, 'GET', '/leads/dashboard/summary')).body.data.metrics.total_active as number;
  const before = await active();
  await page.goto(`/leads/${lead.id}`);
  await page.getByRole('button', { name: 'Archive', exact: true }).click();
  await page.getByLabel('Archive reason').fill('Asked to be removed');
  await page.getByRole('button', { name: 'Archive lead' }).click();
  await expect(page.getByText(/This lead was archived on/)).toBeVisible();
  await expect(page.getByRole('link', { name: 'Edit' })).toHaveCount(0);
  expect(await active()).toBe(before - 1);
  expect((await api(page, 'PATCH', `/leads/${lead.id}`, { city: 'x' })).status).toBe(409);
  await page.goto('/leads/archived');
  await search(page, lead.lead_number);
  await page.getByRole('link', { name: lead.display_name }).click();
  await page.getByRole('button', { name: 'Restore lead' }).click();
  await said(page, 'Lead restored.');
  await page.reload();
  await expect(page.getByRole('link', { name: 'Edit' })).toBeVisible();
  expect(await active()).toBe(before);
  await page.getByRole('button', { name: 'All activity' }).click();
  await expect(page.getByRole('list', { name: 'All activity history' })).toContainText(/Restored/i);
});
