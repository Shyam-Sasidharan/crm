import { Badge } from '@/components/ui/badge';
import type { OrganizationStatus, UserStatus } from '@/types';

interface StatusBadgeProps {
  status: UserStatus | OrganizationStatus | string;
}

export function StatusBadge({ status }: StatusBadgeProps) {
  switch (status) {
    case 'active':
      return <Badge variant="success">Active</Badge>;
    case 'inactive':
      return <Badge variant="danger">Inactive</Badge>;
    case 'pending':
      return <Badge variant="warning">Pending</Badge>;
    default:
      return <Badge variant="neutral">{status}</Badge>;
  }
}
