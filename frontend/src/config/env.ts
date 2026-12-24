export const env = {
  appName: import.meta.env.VITE_APP_NAME || 'Enterprise CRM',
  apiBaseUrl: (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, ''),
  apiPrefix: import.meta.env.VITE_API_PREFIX || '/api/v1',
};

export const apiUrl = `${env.apiBaseUrl}${env.apiPrefix}`;
