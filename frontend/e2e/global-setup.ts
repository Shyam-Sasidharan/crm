import { request } from '@playwright/test';
import { existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { API, APP, DATABASE, fixturePath, sessionDirectory, sessionFile, type Fixture } from './isolation';

/**
 * Stops the whole run unless the browser, the frontend and the running backend are all proven to use the isolated database.
 * Nothing is written before every read-only check below has passed.
 */
export default async function globalSetup() {
  const refuse = (reason: string): never => { throw new Error(`Browser tests refused to start: ${reason}`); };
  if (process.env.E2E_BASE_URL && process.env.E2E_BASE_URL !== APP) refuse(`E2E_BASE_URL must be ${APP}.`);
  if (process.env.E2E_ADMIN_EMAIL || process.env.E2E_ADMIN_PASSWORD) refuse('remove E2E_ADMIN_EMAIL and E2E_ADMIN_PASSWORD. These tests only use generated accounts.');
  if (!existsSync(fixturePath)) refuse('the generated fixture is missing. Run crm:prepare-e2e against crm_e2e_testing.');
  const fixture = JSON.parse(readFileSync(fixturePath, 'utf8')) as Fixture;
  const accounts = [fixture, ...Object.values(fixture.people ?? {})];
  if (accounts.length < 6 || accounts.some((account) => !account.email.endsWith('@example.test'))) refuse('the fixture is out of date. Run crm:prepare-e2e again.');

  const client = await request.newContext({ extraHTTPHeaders: { Accept: 'application/json' } });
  const probe = await client.get(`${API}/api/v1/testing/database`).catch(() => refuse(`no backend answers on ${API}.`));
  const live = probe.ok() ? ((await probe.json()) as Record<string, string>) : refuse(`the backend on ${API} is not running in the testing environment.`);
  if (live.environment !== 'testing' || live.driver !== 'mysql' || live.database !== DATABASE) refuse(`the backend on ${API} uses ${live.driver}/${live.database}, not mysql/${DATABASE}.`);
  const source = await client.get(`${APP}/src/config/env.ts`).then((response) => response.text()).catch(() => refuse(`no frontend answers on ${APP}.`));
  if (!/"VITE_API_BASE_URL"\s*:\s*"http:\/\/localhost:8001"/.test(source)) refuse(`the frontend on ${APP} does not send its requests to ${API}.`);
  await client.dispose();

  rmSync(sessionDirectory, { recursive: true, force: true });
  mkdirSync(sessionDirectory, { recursive: true });
  for (const [name, account] of Object.entries(fixture.people)) {
    const context = await request.newContext({ extraHTTPHeaders: { Accept: 'application/json', Origin: APP, Referer: `${APP}/` } });
    await context.get(`${API}/sanctum/csrf-cookie`);
    const token = (await context.storageState()).cookies.find((cookie) => cookie.name === 'XSRF-TOKEN')?.value ?? '';
    const login = await context.post(`${API}/api/v1/auth/login`, { data: { email: account.email, password: account.password }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(token) } });
    if (!login.ok()) refuse(`the generated ${name} account could not sign in (${login.status()}).`);
    await context.storageState({ path: sessionFile(name) });
    await context.dispose();
  }
  console.log(`Isolation confirmed: ${APP} -> ${API} -> ${live.database}`);
  return () => rmSync(sessionDirectory, { recursive: true, force: true });
}
