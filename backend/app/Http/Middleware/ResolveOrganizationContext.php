<?php

namespace App\Http\Middleware;

use App\Services\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOrganizationContext
{
    public function __construct(private readonly OrganizationContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $rawHeader = $request->header('X-Organization-Id');
            $rawQuery = $request->query('organization_id');
            $requestedId = null;

            if (is_string($rawHeader) && $rawHeader !== '' && ctype_digit($rawHeader)) {
                $requestedId = (int) $rawHeader;
            } elseif (is_string($rawQuery) && $rawQuery !== '' && ctype_digit($rawQuery)) {
                $requestedId = (int) $rawQuery;
            }

            $this->context->resolveForUser($user, $requestedId);
        }

        return $next($request);
    }
}
