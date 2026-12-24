import * as React from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { setUnauthorizedHandler } from '@/lib/api';
import { authService, type LoginInput } from '@/services/auth.service';
import { useTheme } from '@/hooks/useTheme';
import type { AuthPayload, OrganizationSettings, User } from '@/types';

interface AuthContextValue {
  user: User | null;
  settings: OrganizationSettings | null;
  isLoading: boolean;
  isAuthenticated: boolean;
  timezone: string;
  paginationSize: number;
  appName: string;
  login: (input: LoginInput) => Promise<AuthPayload>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
  updateSettingsCache: (settings: OrganizationSettings) => void;
  updateUserCache: (user: User) => void;
  hasPermission: (permission: string) => boolean;
  hasAnyPermission: (permissions: string[]) => boolean;
}

const AuthContext = React.createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const qc = useQueryClient();
  const { setTheme } = useTheme();
  const [user, setUser] = React.useState<User | null>(null);
  const [settings, setSettings] = React.useState<OrganizationSettings | null>(null);
  const [isLoading, setIsLoading] = React.useState(true);

  const applyPayload = React.useCallback(
    (payload: AuthPayload | null) => {
      setUser(payload?.user ?? null);
      setSettings(payload?.settings ?? null);
      if (payload?.settings?.preferences?.theme) {
        setTheme(payload.settings.preferences.theme);
      }
      const organizationName = payload?.settings?.general?.name ?? payload?.user?.organization?.name;
      if (organizationName) {
        document.title = organizationName;
      }
    },
    [setTheme],
  );

  const clearSession = React.useCallback(() => {
    setUser(null);
    setSettings(null);
    qc.clear();
  }, [qc]);

  React.useEffect(() => {
    setUnauthorizedHandler(clearSession);
  }, [clearSession]);

  const refreshUser = React.useCallback(async () => {
    try {
      const payload = await authService.me();
      applyPayload(payload);
    } catch {
      setUser(null);
      setSettings(null);
    }
  }, [applyPayload]);

  React.useEffect(() => {
    let active = true;
    (async () => {
      try {
        const payload = await authService.me();
        if (active) applyPayload(payload);
      } catch {
        if (active) {
          setUser(null);
          setSettings(null);
        }
      } finally {
        if (active) setIsLoading(false);
      }
    })();
    return () => {
      active = false;
    };
  }, [applyPayload]);

  const login = React.useCallback(
    async (input: LoginInput) => {
      const payload = await authService.login(input);
      qc.clear();
      applyPayload(payload);
      return payload;
    },
    [applyPayload, qc],
  );

  const logout = React.useCallback(async () => {
    try {
      await authService.logout();
    } finally {
      clearSession();
    }
  }, [clearSession]);

  const updateSettingsCache = React.useCallback(
    (next: OrganizationSettings) => {
      setSettings(next);
      if (next.preferences?.theme) {
        setTheme(next.preferences.theme);
      }
      if (next.general?.name) {
        document.title = next.general.name;
      }
    },
    [setTheme],
  );

  const updateUserCache = React.useCallback((next: User) => {
    setUser(next);
  }, []);

  const hasPermission = React.useCallback(
    (permission: string) => {
      if (!user) return false;
      if (user.is_super_admin) return true;
      return user.permissions?.includes(permission) ?? false;
    },
    [user],
  );

  const hasAnyPermission = React.useCallback(
    (permissions: string[]) => permissions.some((p) => hasPermission(p)),
    [hasPermission],
  );

  const value = React.useMemo<AuthContextValue>(
    () => ({
      user,
      settings,
      isLoading,
      isAuthenticated: Boolean(user),
      timezone: settings?.regional?.timezone ?? user?.organization?.timezone ?? 'Asia/Kolkata',
      paginationSize: settings?.preferences?.default_pagination_size ?? 20,
      appName: settings?.general?.name ?? user?.organization?.name ?? 'Enterprise CRM',
      login,
      logout,
      refreshUser,
      updateSettingsCache,
      updateUserCache,
      hasPermission,
      hasAnyPermission,
    }),
    [
      user,
      settings,
      isLoading,
      login,
      logout,
      refreshUser,
      updateSettingsCache,
      updateUserCache,
      hasPermission,
      hasAnyPermission,
    ],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = React.useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
