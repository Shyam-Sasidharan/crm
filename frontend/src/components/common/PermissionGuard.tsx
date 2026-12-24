import * as React from 'react';
import { useAuth } from '@/hooks/useAuth';

interface PermissionGuardProps {
  permission: string | string[];
  requireAll?: boolean;
  fallback?: React.ReactNode;
  children: React.ReactNode;
}

export function PermissionGuard({
  permission,
  requireAll = false,
  fallback = null,
  children,
}: PermissionGuardProps) {
  const { hasPermission, hasAnyPermission } = useAuth();

  const allowed = Array.isArray(permission)
    ? requireAll
      ? permission.every((p) => hasPermission(p))
      : hasAnyPermission(permission)
    : hasPermission(permission);

  return allowed ? <>{children}</> : <>{fallback}</>;
}
