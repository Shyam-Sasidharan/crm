<?php

namespace App\Models;

use App\Enums\RoleScope;
use App\Support\PermissionRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    public function users(): \Illuminate\Database\Eloquent\Relations\MorphToMany
    {
        return $this->morphedByMany(
            User::class,
            'model',
            config('permission.table_names.model_has_roles'),
            config('permission.column_names.role_pivot_key') ?: 'role_id',
            config('permission.column_names.model_morph_key'),
        );
    }
    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'name',
        'guard_name',
        'scope',
        'is_system',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'scope' => RoleScope::class,
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Roles visible to an organization admin (system org-scoped roles + their org's custom roles).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleToOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where(function (Builder $q) use ($organizationId) {
            $q->where(function (Builder $sys) {
                $sys->whereNull('organization_id')
                    ->where('scope', RoleScope::Organization->value);
            })->orWhere('organization_id', $organizationId);
        });
    }

    public function isPlatformScope(): bool
    {
        return $this->scope === RoleScope::Platform;
    }

    public function isSuperAdminRole(): bool
    {
        return $this->is_system && $this->name === PermissionRegistry::SUPER_ADMIN_ROLE;
    }

    /**
     * @return list<string>
     */
    public function lockedPermissions(): array
    {
        return $this->is_system ? PermissionRegistry::lockedPermissions($this->name) : [];
    }
}
