import { Badge } from '@/components/ui/badge';
import type { User } from '@/types';
import { formatDateTime } from '@/utils/format';

const invitations = {
  sent: 'Invitation open until',
  expired: 'Invitation expired',
  revoked: 'Invitation revoked',
  not_sent: 'Not invited yet',
};

/** Whether the address is confirmed, kept apart from the account status, plus invitation and delivery problems. */
export function EmailStatus({ user, timezone }: { user: User; timezone: string }) {
  const { invitation_status: invitation, last_email: email } = user;

  return (
    <div className="min-w-40 space-y-1">
      <Badge variant={user.email_verified_at ? 'success' : 'neutral'}>{user.email_verified_at ? 'Verified' : 'Not verified'}</Badge>
      {invitation && (
        <p className="text-xs text-muted-foreground">
          {invitations[invitation]}
          {invitation === 'sent' && ` ${formatDateTime(user.invitation_expires_at ?? null, timezone)}`}
        </p>
      )}
      {email && email.status !== 'accepted' && (
        <p className="max-w-64 whitespace-normal text-xs font-medium text-danger">Last email not sent: {email.error}</p>
      )}
    </div>
  );
}
