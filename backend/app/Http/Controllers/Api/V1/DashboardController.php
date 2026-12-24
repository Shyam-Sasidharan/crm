<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\OrganizationContext;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly OrganizationContext $orgContext)
    {
    }

    public function summary(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can('dashboard.view'), 403, 'You do not have permission to view the dashboard.');

        $scopedOrgId = $this->orgContext->isPlatformScope() ? null : $this->orgContext->id();

        $userQuery = User::query();
        $roleQuery = Role::query();

        if ($scopedOrgId !== null) {
            $userQuery->where('organization_id', $scopedOrgId);
            $roleQuery->visibleToOrganization($scopedOrgId);
        }

        $totalUsers = (clone $userQuery)->count();
        $activeUsers = (clone $userQuery)->where('status', UserStatus::Active->value)->count();
        $inactiveUsers = (clone $userQuery)->where('status', UserStatus::Inactive->value)->count();
        $pendingUsers = (clone $userQuery)->where('status', UserStatus::Pending->value)->count();
        $totalRoles = $roleQuery->count();

        $recentUsers = (clone $userQuery)
            ->with(['roles', 'organization'])
            ->latest('created_at')
            ->limit(5)
            ->get();

        $organizationStats = null;
        if ($actor->isSuperAdmin()) {
            $organizationStats = [
                'total' => Organization::query()->count(),
                'active' => Organization::query()->where('status', OrganizationStatus::Active->value)->count(),
                'inactive' => Organization::query()->where('status', OrganizationStatus::Inactive->value)->count(),
            ];
        }

        $activeOrg = $this->orgContext->organization() ?? $actor->organization;

        return ApiResponse::success([
            'metrics' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'inactive_users' => $inactiveUsers,
                'pending_users' => $pendingUsers,
                'total_roles' => $totalRoles,
            ],
            'organization_stats' => $organizationStats,
            'organization' => $activeOrg ? [
                'id' => $activeOrg->id,
                'name' => $activeOrg->name,
                'slug' => $activeOrg->slug,
                'logo_url' => $activeOrg->logo_url,
                'timezone' => $activeOrg->timezone,
                'currency' => $activeOrg->currency,
                'country' => $activeOrg->country,
                'status' => $activeOrg->status->value,
            ] : null,
            'recent_users' => UserResource::collection($recentUsers)->resolve(),
        ], 'Dashboard summary retrieved.');
    }

    public function recentActivity(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can('dashboard.view'), 403, 'You do not have permission to view dashboard activity.');

        if (! $actor->can('audit_logs.view')) {
            return ApiResponse::success([], 'Recent activity retrieved.');
        }

        $query = AuditLog::query()->with(['user', 'organization'])->latest('created_at');

        if (! $this->orgContext->isPlatformScope() && $this->orgContext->id() !== null) {
            $query->where('organization_id', $this->orgContext->id());
        }

        $logs = $query->limit(10)->get();

        return ApiResponse::success(
            AuditLogResource::collection($logs)->resolve(),
            'Recent activity retrieved.',
        );
    }
}
