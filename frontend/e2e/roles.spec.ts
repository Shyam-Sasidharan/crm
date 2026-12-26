import type { Page } from '@playwright/test';
import { api, expect, fixture, login, test, unique } from './support';

/** Role management through the real screens, API and isolated database. */
test.beforeEach(({}, info) => { test.skip(info.project.name !== 'chromium-1440', 'Business scenario, runs once'); }); // eslint-disable-line no-empty-pattern

type RoleRow = { id: number; name: string; is_system: boolean; description: string | null; permissions: string[]; organization_id: number | null };
const roles = async (page: Page) => (await api(page, 'GET', '/roles')).body.data as RoleRow[];
const systemRole = async (page: Page, name: string) => (await roles(page)).find((role) => role.is_system && role.name === name)!;
const card = (page: Page, name: string) => page.locator('div.flex.flex-col.justify-between').filter({ has: page.getByText(name, { exact: true }) }).first();

async function edit(page: Page, name: string) {
  await page.goto('/roles');
  await card(page, name).getByRole('button', { name: 'Edit' }).click();
  await expect(page.getByRole('dialog').getByRole('checkbox').first()).toBeVisible();
}
async function save(page: Page) {
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page.getByText('Role updated successfully.').first()).toBeVisible();
  await expect(page.getByRole('dialog')).toHaveCount(0);
}

test('Super Admin edits both administrator roles and other system roles', async ({ page }) => {
  test.setTimeout(120_000);
  await login(page, fixture());
  const before = await Promise.all(['Super Admin', 'Organization Admin', 'Support Executive'].map((name) => systemRole(page, name)));
  try {
    await edit(page, 'Super Admin');
    await expect(page.getByText(/always has every permission/i)).toBeVisible();
    await page.getByLabel('Description').fill('Edited in the browser');
    await save(page);
    expect(await systemRole(page, 'Super Admin')).toMatchObject({ description: 'Edited in the browser', permissions: before[0].permissions });

    await edit(page, 'Organization Admin');
    await expect(page.getByRole('checkbox', { name: /users\.assign_roles/ })).toBeDisabled();
    if (process.env.SHOT) await page.screenshot({ path: process.env.SHOT });
    await page.getByRole('checkbox', { name: /leads\.export/ }).click();
    await save(page);
    expect((await systemRole(page, 'Organization Admin')).permissions).not.toContain('leads.export');

    await edit(page, 'Support Executive');
    await page.getByRole('checkbox', { name: /leads\.create/ }).click();
    await save(page);
    expect((await systemRole(page, 'Support Executive')).permissions).toContain('leads.create');
  } finally {
    for (const role of before) await api(page, 'PATCH', `/roles/${role.id}`, { description: role.description, permissions: role.permissions });
  }
  for (const role of before) expect((await systemRole(page, role.name)).permissions.sort()).toEqual(role.permissions.sort());
});

test('Super Admin runs a role through its life in another organization', async ({ page }) => {
  test.setTimeout(120_000);
  await login(page, fixture());
  const { outsider } = fixture().people;
  const orgB = (await api(page, 'GET', `/users/${outsider.id}`)).body.data.organization as { id: number; name: string };
  const name = unique('Agent');

  await page.goto('/roles');
  await page.getByRole('button', { name: 'Create Role' }).click();
  await page.getByLabel(/role name/i).fill(name);
  await page.getByLabel('Organization', { exact: true }).selectOption({ label: orgB.name });
  await page.getByRole('checkbox', { name: 'Organizations', exact: true }).click();
  await page.getByRole('button', { name: 'Create role', exact: true }).click();
  await expect(page.getByText('Role created successfully.').first()).toBeVisible();
  await expect(card(page, name)).toContainText(orgB.name);
  const created = (await roles(page)).find((role) => role.name === name)!;
  expect(created.organization_id).toBe(orgB.id);
  expect(created.permissions).toContain('organizations.view');
  expect(created.permissions).not.toContain('organizations.create');

  // Give the role to someone in that organization. People elsewhere are not offered it.
  const email = `${name.toLowerCase().replace(/\s/g, '-')}@example.test`;
  const password = `Aa1${crypto.randomUUID()}`;
  const member = (await api(page, 'POST', '/users', { name: `Member ${name}`, email, organization_id: orgB.id, roles: ['Viewer'], send_invitation: false, password, password_confirmation: password })).body.data;
  await page.goto('/users');
  await page.getByPlaceholder(/search name/i).fill(email);
  await page.getByRole('button', { name: `Edit ${member.name}` }).click();
  await page.locator('#eu-role').selectOption(name);
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page.getByText('User updated successfully.').first()).toBeVisible();
  expect((await api(page, 'GET', `/users/${member.id}`)).body.data.roles[0].name).toBe(name);
  await page.getByPlaceholder(/search name/i).fill(fixture().people.viewer.email);
  await page.getByRole('button', { name: `Edit ${fixture().people.viewer.name}` }).click();
  await expect(page.locator('#eu-role').getByRole('option', { name: 'Viewer', exact: true })).toHaveCount(1);
  await expect(page.locator('#eu-role').locator('option', { hasText: name })).toHaveCount(0);

  // Assigned roles cannot be deleted. Free ones can.
  await page.goto('/roles');
  await expect(card(page, name).getByRole('button', { name: 'Delete' })).toBeDisabled();
  expect((await api(page, 'PATCH', `/users/${member.id}`, { roles: ['Viewer'] })).status).toBe(200);
  await page.reload();
  await card(page, name).getByRole('button', { name: 'Delete' }).click();
  await page.getByRole('button', { name: 'Delete role' }).click();
  await expect(page.getByText('Role deleted successfully.').first()).toBeVisible();
  expect((await roles(page)).some((role) => role.name === name)).toBe(false);
  expect((await api(page, 'PATCH', `/users/${member.id}/status`, { status: 'inactive' })).status).toBe(200);
});

test('others cannot manage roles outside their authority', async ({ as }) => {
  const outsider = await as('outsider');
  await outsider.goto('/roles');
  await expect(card(outsider, 'Organization Admin').getByRole('button', { name: 'View permissions' })).toBeVisible();
  await expect(outsider.getByText('Super Admin', { exact: true })).toHaveCount(0);
  const system = await systemRole(outsider, 'Viewer');
  expect((await api(outsider, 'PATCH', `/roles/${system.id}`, { permissions: ['users.view'] })).status).toBe(403);
  expect((await api(outsider, 'DELETE', `/roles/${system.id}`)).status).toBe(403);
  expect((await api(outsider, 'GET', `/users/${fixture().people.viewer.id}`)).status).toBe(403);

  const viewer = await as('viewer');
  await viewer.goto('/roles');
  await expect(viewer.getByText(/do not have permission to view this page/i)).toBeVisible();
  expect((await api(viewer, 'GET', '/roles')).status).toBe(403);
  expect((await api(viewer, 'POST', '/roles', { name: unique('Rogue') })).status).toBe(403);
  expect((await api(viewer, 'PATCH', `/roles/${system.id}`, { description: 'x' })).status).toBe(403);
});
