import axios from 'axios';
import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import type { ApiErrorPayload } from '@/types';

export function getApiErrorMessage(error: unknown, fallback = 'Something went wrong. Please try again.'): string {
  if (axios.isAxiosError<ApiErrorPayload>(error)) {
    if (error.response?.data?.message) {
      return error.response.data.message;
    }
    if (error.code === 'ERR_NETWORK') {
      return 'Unable to reach the server. Please check your connection and try again.';
    }
  }
  if (error instanceof Error && error.message) {
    return error.message;
  }
  return fallback;
}

export function applyServerValidationErrors<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
): boolean {
  if (!axios.isAxiosError<ApiErrorPayload>(error)) return false;
  const errors = error.response?.data?.errors;
  if (!errors) return false;

  let applied = false;
  Object.entries(errors).forEach(([field, messages]) => {
    if (messages?.length) {
      setError(field as Path<T>, { type: 'server', message: messages[0] });
      applied = true;
    }
  });
  return applied;
}
