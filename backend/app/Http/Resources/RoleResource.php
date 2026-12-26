<?php

namespace App\Http\Resources;

use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => $this->organization?->only(['id', 'name'])),
            'name' => $this->name,
            'scope' => $this->scope->value,
            'is_system' => $this->is_system,
            'description' => $this->description,
            'users_count' => $this->whenCounted('users'),
            'permissions' => $this->whenLoaded(
                'permissions',
                fn () => $this->resource->isSuperAdminRole()
                    ? PermissionRegistry::allPermissions()
                    : $this->permissions->pluck('name')->values()->all()
            ),
            'locked_permissions' => $this->resource->lockedPermissions(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
