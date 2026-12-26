import axios from 'axios';
import type { DuplicateResult } from '@/services/leads.service';

export const PRIORITIES = ['low', 'medium', 'high', 'urgent'] as const;
export const INTEREST_LEVELS = ['cold', 'warm', 'hot', 'unknown'] as const;
export const CONTACT_OUTCOMES = {
  contacted_successfully: 'Contacted successfully',
  not_reachable: 'Not reachable',
  no_response: 'No response',
  callback_requested: 'Callback requested',
  interested: 'Interested',
  not_interested: 'Not interested',
  requirement_collected: 'Requirement collected',
} as const;

export const titleCase = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());

export function saveBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = filename;
  anchor.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function duplicatesFrom(error: unknown): DuplicateResult | null {
  if (!axios.isAxiosError<{ data?: DuplicateResult }>(error) || error.response?.status !== 409) return null;
  return error.response.data?.data?.matches ? error.response.data.data : null;
}

/** wa.me needs a full international number, so numbers without a country code are not linked. */
export function whatsappLink(phone?: string | null): string | null {
  const value = phone?.trim() ?? '';
  if (!/^(\+|00)/.test(value)) return null;
  return `https://wa.me/${value.replace(/\D/g, '').replace(/^00/, '')}`;
}

export const PRESETS = {
  today: 'Today', yesterday: 'Yesterday', last_7_days: 'Last 7 days', last_30_days: 'Last 30 days', this_month: 'This month', last_month: 'Last month', all: 'All time', custom: 'Custom dates',
} as const;
export type Preset = keyof typeof PRESETS;

/** Whole days as the organization's calendar shows them, which may differ from the viewer's own clock. */
export function dateRange(preset: Preset, timezone: string, now = new Date()): { from?: string; to?: string } {
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
  const [year, month, day] = today.split('-').map(Number);
  const date = (y: number, m: number, d: number) => new Date(Date.UTC(y, m, d)).toISOString().slice(0, 10);
  const back = (days: number) => date(year, month - 1, day - days);
  switch (preset) {
    case 'today': return { from: today, to: today };
    case 'yesterday': return { from: back(1), to: back(1) };
    case 'last_7_days': return { from: back(6), to: today };
    case 'last_30_days': return { from: back(29), to: today };
    case 'this_month': return { from: date(year, month - 1, 1), to: today };
    case 'last_month': return { from: date(year, month - 2, 1), to: date(year, month - 1, 0) };
    default: return {};
  }
}
