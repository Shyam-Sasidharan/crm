import axios, { AxiosError } from 'axios';
import { apiUrl, env } from '@/config/env';
import type { ApiErrorPayload } from '@/types';

let unauthorizedHandler: (() => void) | null = null;
let csrfPromise: Promise<void> | null = null;

export function setUnauthorizedHandler(handler: () => void) {
  unauthorizedHandler = handler;
}

export const api = axios.create({
  baseURL: apiUrl,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

export async function ensureCsrfCookie(force = false): Promise<void> {
  if (force) {
    csrfPromise = null;
  }

  if (!csrfPromise) {
    csrfPromise = axios
      .get(`${env.apiBaseUrl}/sanctum/csrf-cookie`, {
        withCredentials: true,
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      })
      .then(() => undefined)
      .catch((err) => {
        csrfPromise = null;
        throw err;
      });
  }

  return csrfPromise;
}

api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError<ApiErrorPayload>) => {
    const status = error.response?.status;
    const url = error.config?.url ?? '';

    // Avoid infinite loops on login/me checks
    if (status === 401 && !url.includes('/auth/login') && !url.includes('/auth/me')) {
      unauthorizedHandler?.();
    }

    if (status === 419 && error.config && !(error.config as { _retried?: boolean })._retried) {
      (error.config as { _retried?: boolean })._retried = true;
      await ensureCsrfCookie(true);
      return api.request(error.config);
    }

    return Promise.reject(error);
  },
);
