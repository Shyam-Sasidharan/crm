import { ShieldAlert } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Button } from '@/components/ui/button';

export default function AccessDeniedPage() {
  return (
    <div className="flex min-h-[70vh] flex-col items-center justify-center px-4 text-center">
      <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-warning-soft text-warning">
        <ShieldAlert className="h-7 w-7" aria-hidden="true" />
      </div>
      <p className="text-sm font-semibold uppercase tracking-wider text-warning">403 Forbidden</p>
      <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">Access denied</h1>
      <p className="mt-2 max-w-md text-sm text-muted-foreground">
        You do not have permission to view this page. Contact your organization administrator if you believe this is an error.
      </p>
      <Button asChild className="mt-6">
        <Link to="/">Return to dashboard</Link>
      </Button>
    </div>
  );
}
