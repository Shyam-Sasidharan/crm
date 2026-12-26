import { useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { authService } from '@/services/auth.service';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { getApiErrorMessage } from '@/utils/errors';

export default function VerifyEmailPage() {
  const [params] = useSearchParams();
  const [id, hash, expires, signature] = ['id', 'hash', 'expires', 'signature'].map((key) => params.get(key) ?? '');
  const complete = Boolean(id && hash && expires && signature);

  const query = useQuery({
    queryKey: ['verify-email', id, hash, expires, signature],
    queryFn: () => authService.verifyEmail(id, hash, { expires, signature }),
    enabled: complete,
    retry: false,
    staleTime: Infinity,
    refetchOnWindowFocus: false,
  });

  const failed = !complete || query.isError;
  const title = failed ? 'Email address not confirmed' : query.isSuccess ? 'Email address confirmed' : 'Confirming your email address';
  const text = !complete
    ? 'This link is incomplete. Open the full link from your email.'
    : query.isError
      ? `${getApiErrorMessage(query.error)} Ask your administrator for a new verification email.`
      : (query.data ?? 'One moment, please.');

  return (
    <Card className="border-border shadow-sm">
      <CardHeader className="space-y-1.5">
        <CardTitle className="text-xl">{title}</CardTitle>
        <CardDescription role={failed ? 'alert' : 'status'}>{text}</CardDescription>
      </CardHeader>
      <CardContent>
        <Button asChild className="w-full" variant={query.isSuccess ? 'default' : 'outline'}>
          <Link to="/">Continue to the CRM</Link>
        </Button>
      </CardContent>
    </Card>
  );
}
