import { expect, test as base, type BrowserContext, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { API, APP, fixturePath, isolated, sessionFile, type Fixture, type PersonName } from './isolation';

export const fixture = () => JSON.parse(readFileSync(fixturePath, 'utf8')) as Fixture;
export const unique = (label = 'Lead') => `${label} ${randomUUID().slice(0, 8)}`;
let phones = 0;
/** Synthetic numbers that cannot repeat within a run, so tests never trip over each other's duplicates. */
export const phone = () => `+9190${String(Date.now()).slice(-6)}${String(phones++ % 100).padStart(2, '0')}`;

/** Aborts and records anything addressed outside the isolated servers. */
async function guard(context: BrowserContext, blocked: string[]) {
  await context.route((url) => /^https?:$/.test(url.protocol) && !isolated.includes(url.origin), (route) => {
    blocked.push(route.request().url());
    return route.abort();
  });
}

export const test = base.extend<{ blocked: string[]; guarded: void; as: (person: PersonName) => Promise<Page> }>({
  blocked: async ({}, provide) => { // eslint-disable-line no-empty-pattern
    const blocked: string[] = [];
    await provide(blocked);
    expect(blocked, 'requests to servers outside the isolated environment').toEqual([]);
  },
  guarded: [async ({ context, blocked }, provide) => {
    await guard(context, blocked);
    await provide();
  }, { auto: true }],
  as: async ({ browser, blocked, contextOptions, viewport }, provide) => {
    const contexts: BrowserContext[] = [];
    await provide(async (person) => {
      const context = await browser.newContext({ ...contextOptions, viewport, baseURL: APP, storageState: sessionFile(person), acceptDownloads: true });
      contexts.push(context);
      await guard(context, blocked);
      return context.newPage();
    });
    for (const context of contexts) await context.close();
  },
});
export { expect };

export async function api(page: Page, method: string, path: string, data?: unknown) {
  const token = (await page.context().cookies(API)).find((cookie) => cookie.name === 'XSRF-TOKEN')?.value;
  const response = await page.request.fetch(`${API}/api/v1${path}`, {
    method, data, headers: { Accept: 'application/json', Origin: APP, 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': decodeURIComponent(token ?? '') },
  });
  const type = response.headers()['content-type'] ?? '';
  return { status: response.status(), body: type.includes('json') ? await response.json() : await response.text() };
}

export async function login(page: Page, account: { email: string; password: string }) {
  await page.goto('/login');
  await page.getByLabel(/email address/i).fill(account.email);
  await page.locator('#password').fill(account.password);
  await page.getByRole('button', { name: /^sign in$/i }).click();
  await expect(page).toHaveURL(`${APP}/`);
}

/** Arranges data quickly. The behaviour under test always goes through the screens. */
export async function makeLead(page: Page, data: Record<string, unknown> = {}) {
  const sources = await api(page, 'GET', '/lead-configuration/sources');
  const created = await api(page, 'POST', '/leads', { display_name: unique(), phone: phone(), lead_source_id: sources.body.data[0].id, ...data });
  expect(created.status, JSON.stringify(created.body)).toBe(201);
  return created.body.data as { id: number; lead_number: string; display_name: string; phone: string; email: string | null };
}
export const getLead = async (page: Page, id: number) => (await api(page, 'GET', `/leads/${id}`)).body.data;
export async function configured(page: Page, type: string, name: string): Promise<number> {
  const list = (await api(page, 'GET', `/lead-configuration/${type}`)).body.data as Array<{ id: number; name: string }>;
  const found = list.find((item) => item.name === name);
  expect(found, `${type}: ${name}`).toBeTruthy();
  return found!.id;
}
/** Finds a row in the lead list by searching for it through the page. */
export async function search(page: Page, text: string) {
  await page.getByLabel('Search leads').fill(text);
  await expect(page).toHaveURL(new RegExp(`search=${encodeURIComponent(text).replace(/%20/g, '(\\+|%20)')}`));
  await expect(page.getByRole('region', { name: 'Lead list' })).toHaveAttribute('aria-busy', 'false');
}
export const row = (page: Page, text: string) => page.getByRole('row').filter({ hasText: text });
/** Waits for entrances and fades to end, so a scan reads the colours people actually see. Endless ones, such as skeletons, are left out. */
export const motionSettled = (page: Page) => page.evaluate(async () => {
  await Promise.all(document.getAnimations().filter((item) => item.effect?.getTiming().iterations !== Infinity).map((item) => item.finished.catch(() => undefined)));
});
export const noOverflow = async (page: Page) => expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
