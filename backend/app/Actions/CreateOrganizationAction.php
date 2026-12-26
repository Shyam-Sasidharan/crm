<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrganizationAction
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly SeedLeadConfigurationAction $seedLeadConfiguration,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $actor = null): Organization
    {
        return DB::transaction(function () use ($data, $actor) {
            $slug = ! empty($data['slug'])
                ? Str::slug($data['slug'])
                : $this->generateUniqueSlug($data['name']);

            $defaults = config('crm.defaults');

            $organization = Organization::query()->create([
                'name' => $data['name'],
                'slug' => $slug,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'website' => $data['website'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'state' => $data['state'] ?? $defaults['state'],
                'country' => $data['country'] ?? $defaults['country'],
                'postal_code' => $data['postal_code'] ?? null,
                'timezone' => $data['timezone'] ?? $defaults['timezone'],
                'currency' => strtoupper((string) ($data['currency'] ?? $defaults['currency'])),
                'status' => $data['status'] ?? OrganizationStatus::Active->value,
            ]);

            $this->settingsService->seedDefaults($organization);
            $this->seedLeadConfiguration->execute($organization->id);

            $this->auditLogger->log(
                action: AuditAction::OrganizationCreated,
                actor: $actor,
                subject: $organization,
                newValues: $organization->only([
                    'name', 'slug', 'email', 'phone', 'country', 'timezone', 'currency', 'status',
                ]),
                organizationId: $organization->id,
            );

            return $organization;
        });
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organization';
        $slug = $base;
        $counter = 1;

        while (Organization::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
