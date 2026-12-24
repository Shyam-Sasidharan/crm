import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import LoginPage from '@/pages/auth/LoginPage';
import * as useAuthModule from '@/hooks/useAuth';

describe('LoginPage', () => {
  it('displays validation errors when submitted empty', async () => {
    vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
      login: vi.fn(),
    } as unknown as ReturnType<typeof useAuthModule.useAuth>);

    render(
      <MemoryRouter>
        <LoginPage />
      </MemoryRouter>,
    );

    await userEvent.click(screen.getByRole('button', { name: /sign in/i }));

    expect(await screen.findByText(/enter a valid email address/i)).toBeInTheDocument();
    expect(await screen.findByText(/password is required/i)).toBeInTheDocument();
  });

  it('calls login and renders error message on failure', async () => {
    const mockLogin = vi.fn().mockRejectedValue(new Error('These credentials do not match our records.'));
    vi.spyOn(useAuthModule, 'useAuth').mockReturnValue({
      login: mockLogin,
    } as unknown as ReturnType<typeof useAuthModule.useAuth>);

    render(
      <MemoryRouter>
        <LoginPage />
      </MemoryRouter>,
    );

    await userEvent.type(screen.getByLabelText(/email address/i), 'user@example.com');
    await userEvent.type(screen.getByLabelText(/^password/i), 'WrongPassword123');
    await userEvent.click(screen.getByRole('button', { name: /sign in/i }));

    await waitFor(() => {
      expect(mockLogin).toHaveBeenCalledWith({
        email: 'user@example.com',
        password: 'WrongPassword123',
        remember: false,
      });
    });

    expect(await screen.findByRole('alert')).toHaveTextContent(/these credentials do not match/i);
  });
});
