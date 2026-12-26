<?php

namespace App\Http\Resources;

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function __construct($resource, private readonly bool $includePermissions = false)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->whenLoaded('roles', fn () => $this->roles->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'scope' => $role->scope->value,
            'is_system' => $role->is_system,
        ])->values()->all());

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => $this->organization ? [
                'id' => $this->organization->id,
                'name' => $this->organization->name,
                'slug' => $this->organization->slug,
                'logo_url' => $this->organization->logo_url,
                'timezone' => $this->organization->timezone,
                'currency' => $this->organization->currency,
                'status' => $this->organization->status->value,
            ] : null),
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_url,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_super_admin' => $this->isSuperAdmin(),
            'email_verified_at' => $this->email_verified_at?->toIso8601ZuluString(),
            'last_login_at' => $this->last_login_at?->toIso8601ZuluString(),
            'invitation_sent_at' => $this->invitation_sent_at?->toIso8601ZuluString(),
            'invitation_pending' => $this->invitation_token_hash !== null && $this->invitation_expires_at?->isFuture(),
            'invitation_expires_at' => $this->invitation_expires_at?->toIso8601ZuluString(),
            'invitation_status' => $this->invitationStatus(),
            // Mail server problems are shown only to people who can act on them.
            'last_email' => $this->when(
                $this->relationLoaded('latestEmail') && $request->user()?->can('users.update'),
                fn () => $this->latestEmail?->summary(),
            ),
            'roles' => $roles,
            'permissions' => $this->when(
                $this->includePermissions,
                fn () => $this->isSuperAdmin()
                    ? PermissionRegistry::allPermissions()
                    : $this->getAllPermissions()->pluck('name')->values()->all()
            ),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
