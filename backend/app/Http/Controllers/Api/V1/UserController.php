<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SendUserInvitationAction;
use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Requests\User\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AdminSafetyGuard;
use App\Services\AuditLogger;
use App\Services\OrganizationContext;
use App\Services\RoleAuthorizationService;
use App\Support\ApiResponse;
use App\Support\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class UserController extends Controller
{
    public function __construct(
        private readonly OrganizationContext $orgContext,
        private readonly RoleAuthorizationService $roleAuth,
        private readonly AdminSafetyGuard $safetyGuard,
        private readonly SendUserInvitationAction $sendInvitation,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $query = User::query()->with(['organization', 'roles']);

        if (! $this->orgContext->isPlatformScope() && $this->orgContext->id() !== null) {
            $query->where('organization_id', $this->orgContext->id());
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like]);
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($role = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        $allowedSorts = ['name', 'email', 'status', 'last_login_at', 'created_at'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 5), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            UserResource::collection($paginator->items())->resolve(),
            'Users retrieved successfully.',
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $sendInvitation = $request->boolean('send_invitation', true);

        $targetOrgId = $this->resolveTargetOrganizationId($actor, $data['organization_id'] ?? null, $data['roles']);

        $roles = $this->roleAuth->resolveAssignableRoles($actor, $data['roles'], $targetOrgId);

        abort_unless($actor->can('users.assign_roles'), 403);
        abort_if($targetOrgId === null && ! $roles->contains('name', PermissionRegistry::SUPER_ADMIN_ROLE), 422, 'Organization users must belong to an organization.');

        $user = DB::transaction(function () use ($data, $targetOrgId, $roles, $sendInvitation, $actor, $request) {
            $initialStatus = $sendInvitation
                ? UserStatus::Pending->value
                : ($data['status'] ?? UserStatus::Active->value);

            $user = User::query()->create([
                'organization_id' => $targetOrgId,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $sendInvitation ? Str::random(40) : $data['password'],
                'status' => $initialStatus,
                'email_verified_at' => $sendInvitation ? null : now(),
            ]);

            $user->syncRoles($roles);
            $user->load(['organization', 'roles']);

            $this->auditLogger->log(
                action: AuditAction::UserCreated,
                actor: $actor,
                subject: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'organization_id' => $user->organization_id,
                    'status' => $user->status->value,
                    'roles' => $roles->pluck('name')->values()->all(),
                    'send_invitation' => $sendInvitation,
                ],
                organizationId: $user->organization_id,
                request: $request,
            );

            if ($sendInvitation) {
                $this->sendInvitation->execute($user, $actor);
            }

            return $user;
        });

        return ApiResponse::created(
            (new UserResource($user))->resolve(),
            $sendInvitation
                ? 'User created and invitation email sent.'
                : 'User created successfully.',
        );
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        $user->load(['organization', 'roles']);

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User retrieved successfully.',
        );
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $oldSnapshot = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'organization_id' => $user->organization_id,
            'status' => $user->status->value,
            'roles' => $user->roles()->pluck('name')->values()->all(),
        ];

        $newOrgId = $user->organization_id;
        if (array_key_exists('organization_id', $data)) {
            if (! $actor->isSuperAdmin() && $data['organization_id'] !== $actor->organization_id) {
                throw new AccessDeniedHttpException('You cannot move a user to another organization.');
            }
            $newOrgId = $data['organization_id'];
        }

        if (isset($data['status']) && $data['status'] !== $user->status->value) {
            Gate::authorize('updateStatus', $user);
            if ($data['status'] !== UserStatus::Active->value) {
                $this->safetyGuard->ensureCanDeactivate($user, $actor);
            }
        }

        if ($newOrgId !== $user->organization_id) {
            $this->safetyGuard->ensureCanDeactivate($user, $actor);
            // Existing organization roles cannot travel with a transferred user.
            if (! array_key_exists('roles', $data)) {
                return ApiResponse::error('Choose roles for the destination organization.', 422);
            }
        }

        $rolesToSync = null;
        if (array_key_exists('roles', $data)) {
            Gate::authorize('assignRoles', $user);
            $rolesToSync = $this->roleAuth->resolveAssignableRoles($actor, $data['roles'], $newOrgId);
            $this->safetyGuard->ensureCanChangeRoles($user, $rolesToSync->pluck('name')->all());
        }

        $effectiveRoles = $rolesToSync ?? $user->roles;
        abort_if($newOrgId === null && ! $effectiveRoles->contains('name', PermissionRegistry::SUPER_ADMIN_ROLE), 422, 'Organization users must belong to an organization.');

        DB::transaction(function () use ($user, $data, $newOrgId, $rolesToSync, $oldSnapshot, $actor, $request) {
            $fields = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'status']));
            $fields['organization_id'] = $newOrgId;

            $user->fill($fields)->save();

            if ($rolesToSync !== null) {
                $user->syncRoles($rolesToSync);

                $this->auditLogger->log(
                    action: AuditAction::UserRoleChanged,
                    actor: $actor,
                    subject: $user,
                    oldValues: ['roles' => $oldSnapshot['roles']],
                    newValues: ['roles' => $rolesToSync->pluck('name')->values()->all()],
                    organizationId: $user->organization_id,
                    request: $request,
                );
            }

            $user->load(['organization', 'roles']);

            $this->auditLogger->log(
                action: AuditAction::UserUpdated,
                actor: $actor,
                subject: $user,
                oldValues: $oldSnapshot,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'organization_id' => $user->organization_id,
                    'status' => $user->status->value,
                    'roles' => $user->roles->pluck('name')->values()->all(),
                ],
                organizationId: $user->organization_id,
                request: $request,
            );
        });

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User updated successfully.',
        );
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateStatus', $user);

        /** @var User $actor */
        $actor = $request->user();
        $newStatus = $request->validated('status');
        $oldStatus = $user->status->value;

        if ($newStatus !== UserStatus::Active->value && $newStatus !== $oldStatus) {
            $this->safetyGuard->ensureCanDeactivate($user, $actor);
        }

        $user->forceFill(['status' => $newStatus])->save();
        $user->load(['organization', 'roles']);

        $this->auditLogger->log(
            action: AuditAction::UserStatusChanged,
            actor: $actor,
            subject: $user,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User status updated successfully.',
        );
    }

    public function resendInvitation(Request $request, User $user): JsonResponse
    {
        Gate::authorize('resendInvitation', $user);

        if ($user->status === UserStatus::Active && $user->email_verified_at !== null) {
            return ApiResponse::error('This user account is already active.', 409);
        }

        $user->load('organization');
        $this->sendInvitation->execute($user, $request->user());

        return ApiResponse::success(
            (new UserResource($user->fresh(['organization', 'roles'])))->resolve(),
            'Invitation email resent successfully.',
        );
    }

    /**
     * @param  list<string>  $roleNames
     */
    private function resolveTargetOrganizationId(User $actor, ?int $requestedOrgId, array $roleNames): ?int
    {
        if (! $actor->isSuperAdmin()) {
            if ($requestedOrgId !== null && $requestedOrgId !== $actor->organization_id) {
                throw new AccessDeniedHttpException('You cannot create users in another organization.');
            }

            return $actor->organization_id;
        }

        if ($requestedOrgId !== null) {
            return $requestedOrgId;
        }

        if (in_array(PermissionRegistry::SUPER_ADMIN_ROLE, $roleNames, true)) {
            return null;
        }

        return $this->orgContext->id() ?? $actor->organization_id;
    }
}
