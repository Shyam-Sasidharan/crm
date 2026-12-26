import path from 'node:path';

export const APP = 'http://localhost:5174';
export const API = 'http://localhost:8001';
export const DATABASE = 'crm_e2e_testing';
/** The only places a test browser may send requests to. */
export const isolated = [APP, API];

const testing = path.resolve('../backend/storage/app/testing');
export const fixturePath = path.join(testing, 'e2e.json');
/** Signed-in sessions live beside the generated accounts, in ignored storage, and are removed after the run. */
export const sessionDirectory = path.join(testing, 'sessions');
export const sessionFile = (person: string) => path.join(sessionDirectory, `${person}.json`);

export type PersonName = 'manager' | 'seller' | 'colleague' | 'viewer' | 'outsider';
export interface Account { email: string; password: string }
export interface Fixture extends Account { organization_id: number; people: Record<PersonName, Account & { id: number; name: string }> }
