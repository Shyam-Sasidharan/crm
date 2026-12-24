<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Request-scoped organization context resolver.
 * Never trusts a client-supplied organization_id unless the authenticated user
 * is an explicitly authorized platform Super Admin.
 */
class OrganizationContext
{
    private ?int $organizationId = null;
    private ?Organization $organization = null;
    private bool $isPlatformScope = false;

    public function resolveForUser(User $user, ?int $requestedOrganizationId = null): void
    {
        if ($user->isSuperAdmin()) {
            if ($requestedOrganizationId !== null) {
                $org = Organization::query()->find($requestedOrganizationId);
                if (! $org) {
                    throw new AccessDeniedHttpException('The requested organization could not be accessed.');
                }

                $this->organizationId = $org->id;
                $this->organization = $org;
                $this->isPlatformScope = false;

                return;
            }

            if ($user->organization_id !== null) {
                $this->organizationId = $user->organization_id;
                $this->organization = $user->organization;
                $this->isPlatformScope = true;

                return;
            }

            $this->organizationId = null;
            $this->organization = null;
            $this->isPlatformScope = true;

            return;
        }

        // Organization-scoped user: strictly bound to their own organization.
        if ($requestedOrganizationId !== null && $requestedOrganizationId !== $user->organization_id) {
            throw new AccessDeniedHttpException('You do not have permission to access another organization.');
        }

        $this->organizationId = $user->organization_id;
        $this->organization = $user->organization;
        $this->isPlatformScope = false;
    }

    public function id(): ?int
    {
        return $this->organizationId;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }

    public function isPlatformScope(): bool
    {
        return $this->isPlatformScope;
    }

    public function setOrganization(?Organization $organization): void
    {
        $this->organization = $organization;
        $this->organizationId = $organization?->id;
    }
}
