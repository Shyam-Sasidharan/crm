<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Enums\RoleScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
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
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(
        private readonly OrganizationContext $orgContext,
        private readonly RoleAuthorizationService $roleAuth,
        private readonly AdminSafetyGuard $safetyGuard,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        /** @var User $actor */
        $actor = $request->user();

        $query = Role::query()->with('permissions')->withCount('users');

        if (! $actor->isSuperAdmin()) {
            $query->visibleToOrganization((int) $actor->organization_id);
        } elseif (! $this->orgContext->isPlatformScope() && $this->orgContext->id() !== null) {
            $query->visibleToOrganization((int) $this->orgContext->id());
        }

        $roles = $query
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(
            RoleResource::collection($roles)->resolve(),
            'Roles retrieved successfully.',
        );
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        Gate::authorize('create', Role::class);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $targetOrgId = $actor->isSuperAdmin()
            ? ($data['organization_id'] ?? $this->orgContext->id())
            : $actor->organization_id;

        $this->ensureUniqueRoleName($data['name'], $targetOrgId);

        $scope = RoleScope::Organization;
        if (! empty($data['permissions'])) {
            Gate::authorize('permissions.assign');
        }
        $permissions = $this->roleAuth->resolveAssignablePermissions(
            $actor,
            $data['permissions'] ?? [],
            $scope,
        );

        $role = DB::transaction(function () use ($data, $targetOrgId, $scope, $permissions, $actor, $request) {
            $role = Role::query()->create([
                'organization_id' => $targetOrgId,
                'name' => trim($data['name']),
                'guard_name' => 'web',
                'scope' => $scope->value,
                'is_system' => false,
                'description' => $data['description'] ?? null,
            ]);

            if ($permissions->isNotEmpty()) {
                $role->syncPermissions($permissions);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $role->load('permissions')->loadCount('users');

            $this->auditLogger->log(
                action: AuditAction::RoleCreated,
                actor: $actor,
                subject: $role,
                newValues: [
                    'name' => $role->name,
                    'description' => $role->description,
                    'organization_id' => $role->organization_id,
                    'permissions' => $role->permissions->pluck('name')->values()->all(),
                ],
                organizationId: $role->organization_id,
                request: $request,
            );

            return $role;
        });

        return ApiResponse::created(
            (new RoleResource($role))->resolve(),
            'Role created successfully.',
        );
    }

    public function show(Role $role): JsonResponse
    {
        Gate::authorize('view', $role);

        $role->load('permissions')->loadCount('users');

        return ApiResponse::success(
            (new RoleResource($role))->resolve(),
            'Role retrieved successfully.',
        );
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        Gate::authorize('update', $role);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $oldValues = [
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => $role->permissions()->pluck('name')->values()->all(),
        ];

        if ($role->is_system && isset($data['name']) && trim($data['name']) !== $role->name) {
            return ApiResponse::error('System role names cannot be changed.', 409);
        }

        if (isset($data['name']) && trim($data['name']) !== $role->name) {
            $this->ensureUniqueRoleName($data['name'], $role->organization_id, $role->id);
        }

        $permissions = null;
        if (array_key_exists('permissions', $data)) {
            Gate::authorize('permissions.assign');
            if (in_array($role->name, [PermissionRegistry::SUPER_ADMIN_ROLE, PermissionRegistry::ORG_ADMIN_ROLE], true) && $role->is_system) {
                return ApiResponse::error('Critical administrator role permissions are protected.', 409);
            }
            $permissions = $this->roleAuth->resolveAssignablePermissions(
                $actor,
                $data['permissions'],
                $role->scope,
            );
        }

        DB::transaction(function () use ($role, $data, $permissions, $oldValues, $actor, $request) {
            $fields = [];
            if (isset($data['name']) && ! $role->is_system) {
                $fields['name'] = trim($data['name']);
            }
            if (array_key_exists('description', $data)) {
                $fields['description'] = $data['description'];
            }
            if (! empty($fields)) {
                $role->fill($fields)->save();
            }

            if ($permissions !== null) {
                $role->syncPermissions($permissions);

                $this->auditLogger->log(
                    action: AuditAction::RolePermissionsUpdated,
                    actor: $actor,
                    subject: $role,
                    oldValues: ['permissions' => $oldValues['permissions']],
                    newValues: ['permissions' => $permissions->pluck('name')->values()->all()],
                    organizationId: $role->organization_id,
                    request: $request,
                );
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $role->load('permissions')->loadCount('users');

            $this->auditLogger->log(
                action: AuditAction::RoleUpdated,
                actor: $actor,
                subject: $role,
                oldValues: $oldValues,
                newValues: [
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('name')->values()->all(),
                ],
                organizationId: $role->organization_id,
                request: $request,
            );
        });

        return ApiResponse::success(
            (new RoleResource($role))->resolve(),
            'Role updated successfully.',
        );
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        Gate::authorize('delete', $role);

        $this->safetyGuard->ensureCanDeleteRole($role);

        $snapshot = [
            'name' => $role->name,
            'description' => $role->description,
            'organization_id' => $role->organization_id,
        ];
        $orgId = $role->organization_id;

        DB::transaction(function () use ($role, $snapshot, $orgId, $request) {
            $role->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->auditLogger->log(
                action: AuditAction::RoleDeleted,
                actor: $request->user(),
                subject: null,
                oldValues: $snapshot,
                organizationId: $orgId,
                request: $request,
            );
        });

        return ApiResponse::success(null, 'Role deleted successfully.');
    }

    private function ensureUniqueRoleName(string $name, ?int $organizationId, ?int $ignoreId = null): void
    {
        $exists = Role::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->where(function ($q) use ($organizationId) {
                $q->whereNull('organization_id');
                if ($organizationId !== null) {
                    $q->orWhere('organization_id', $organizationId);
                }
            })
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['A role with this name already exists in this scope.'],
            ]);
        }
    }
}
