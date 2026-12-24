<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateOrganizationAction;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreOrganizationRequest;
use App\Http\Requests\Organization\UpdateOrganizationRequest;
use App\Http\Requests\Organization\UpdateOrganizationStatusRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly CreateOrganizationAction $createAction,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Organization::class);

        /** @var User $actor */
        $actor = $request->user();

        $query = Organization::query()->withCount('users');

        if (! $actor->isSuperAdmin()) {
            $query->where('id', $actor->organization_id);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $allowedSorts = ['name', 'created_at', 'status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 5), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            OrganizationResource::collection($paginator->items())->resolve(),
            'Organizations retrieved successfully.',
        );
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        Gate::authorize('create', Organization::class);

        $organization = $this->createAction->execute($request->validated(), $request->user());
        $organization->loadCount('users');

        return ApiResponse::created(
            (new OrganizationResource($organization))->resolve(),
            'Organization created successfully.',
        );
    }

    public function show(Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        $organization->loadCount('users');

        return ApiResponse::success(
            (new OrganizationResource($organization))->resolve(),
            'Organization retrieved successfully.',
        );
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('update', $organization);

        $data = $request->validated();
        if (isset($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }

        $oldValues = $organization->only(array_keys($data));
        $organization->fill($data)->save();
        $organization->loadCount('users');

        $this->auditLogger->log(
            action: AuditAction::OrganizationUpdated,
            actor: $request->user(),
            subject: $organization,
            oldValues: $oldValues,
            newValues: $organization->only(array_keys($data)),
            organizationId: $organization->id,
            request: $request,
        );

        return ApiResponse::success(
            (new OrganizationResource($organization))->resolve(),
            'Organization updated successfully.',
        );
    }

    public function updateStatus(UpdateOrganizationStatusRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('updateStatus', $organization);

        $oldStatus = $organization->status->value;
        $newStatus = $request->validated('status');

        $organization->forceFill(['status' => $newStatus])->save();
        $organization->loadCount('users');

        $this->auditLogger->log(
            action: AuditAction::OrganizationStatusChanged,
            actor: $request->user(),
            subject: $organization,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            organizationId: $organization->id,
            request: $request,
        );

        return ApiResponse::success(
            (new OrganizationResource($organization))->resolve(),
            'Organization status updated successfully.',
        );
    }
}
