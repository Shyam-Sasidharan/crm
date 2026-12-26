import { Building2, Moon, Sun } from 'lucide-react';
import { Outlet } from 'react-router-dom';
import { useTheme } from '@/hooks/useTheme';
import { env } from '@/config/env';

export function AuthLayout() {
  const { resolvedTheme, toggleTheme } = useTheme();

  return (
    <div className="flex min-h-screen flex-col bg-background text-foreground">
      <header className="flex items-center justify-between px-4 py-4 sm:px-8">
        <div className="flex items-center gap-2.5">
          <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground">
            <Building2 className="h-5 w-5" aria-hidden="true" />
          </div>
          <span className="text-base font-semibold tracking-tight">{env.appName}</span>
        </div>
        <button
          type="button"
          onClick={toggleTheme}
          aria-label={resolvedTheme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'}
          className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-md border border-border bg-surface text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground"
        >
          {resolvedTheme === 'dark' ? <Sun className="h-4 w-4 animate-icon-in" /> : <Moon className="h-4 w-4 animate-icon-in" />}
        </button>
      </header>
      <main className="flex flex-1 items-center justify-center px-4 pb-12 pt-4">
        <div className="w-full max-w-md">
          <Outlet />
        </div>
      </main>
      <footer className="py-4 text-center text-xs text-muted-foreground">
        &copy; {new Date().getFullYear()} {env.appName}. Secure enterprise workspace.
      </footer>
    </div>
  );
}
