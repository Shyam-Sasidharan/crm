<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class SettingsService
{
    /**
     * @return array{general: array<string, mixed>, regional: array<string, mixed>, preferences: array<string, mixed>}
     */
    public function getForOrganization(Organization $organization): array
    {
        $defaults = config('crm.defaults');

        $stored = Setting::query()
            ->where('organization_id', $organization->id)
            ->get()
            ->groupBy('group');

        $regionalMap = $this->groupValues($stored->get('regional'));
        $prefMap = $this->groupValues($stored->get('preferences'));

        return [
            'general' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
                'email' => $organization->email,
                'phone' => $organization->phone,
                'website' => $organization->website,
                'logo_url' => $organization->logo_url,
                'address' => $organization->address,
                'city' => $organization->city,
                'state' => $organization->state,
                'country' => $organization->country,
                'postal_code' => $organization->postal_code,
            ],
            'regional' => [
                'country' => $regionalMap['country'] ?? $organization->country ?? $defaults['country'],
                'state' => $regionalMap['state'] ?? $organization->state ?? $defaults['state'],
                'timezone' => $regionalMap['timezone'] ?? $organization->timezone ?? $defaults['timezone'],
                'currency' => $regionalMap['currency'] ?? $organization->currency ?? $defaults['currency'],
                'date_format' => $regionalMap['date_format'] ?? $defaults['date_format'],
                'time_format' => $regionalMap['time_format'] ?? $defaults['time_format'],
                'financial_year_start_month' => (int) ($regionalMap['financial_year_start_month'] ?? $defaults['financial_year_start_month']),
            ],
            'preferences' => [
                'default_pagination_size' => (int) ($prefMap['default_pagination_size'] ?? $defaults['pagination_size']),
                'app_display_name' => $prefMap['app_display_name'] ?? $defaults['app_display_name'],
                'theme' => $prefMap['theme'] ?? $defaults['theme'],
            ],
        ];
    }

    public function seedDefaults(Organization $organization): void
    {
        $defaults = config('crm.defaults');

        $entries = [
            ['group' => 'regional', 'key' => 'country', 'value' => $organization->country ?: $defaults['country'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'state', 'value' => $organization->state ?: $defaults['state'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'timezone', 'value' => $organization->timezone ?: $defaults['timezone'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'currency', 'value' => $organization->currency ?: $defaults['currency'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'date_format', 'value' => $defaults['date_format'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'time_format', 'value' => $defaults['time_format'], 'type' => 'string'],
            ['group' => 'regional', 'key' => 'financial_year_start_month', 'value' => (string) $defaults['financial_year_start_month'], 'type' => 'integer'],
            ['group' => 'preferences', 'key' => 'default_pagination_size', 'value' => (string) $defaults['pagination_size'], 'type' => 'integer'],
            ['group' => 'preferences', 'key' => 'app_display_name', 'value' => $defaults['app_display_name'], 'type' => 'string'],
            ['group' => 'preferences', 'key' => 'theme', 'value' => $defaults['theme'], 'type' => 'string'],
        ];

        foreach ($entries as $entry) {
            Setting::query()->firstOrCreate(
                [
                    'organization_id' => $organization->id,
                    'group' => $entry['group'],
                    'key' => $entry['key'],
                ],
                [
                    'value' => $entry['value'],
                    'type' => $entry['type'],
                ]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public function update(Organization $organization, array $data): array
    {
        $old = $this->getForOrganization($organization);

        DB::transaction(function () use ($organization, $data) {
            if (isset($data['general']) && is_array($data['general'])) {
                $generalFields = array_intersect_key($data['general'], array_flip([
                    'name', 'email', 'phone', 'website', 'address', 'city', 'state', 'country', 'postal_code',
                ]));
                if (! empty($generalFields)) {
                    $organization->fill($generalFields);
                }
            }

            if (isset($data['regional']) && is_array($data['regional'])) {
                $orgSync = array_intersect_key($data['regional'], array_flip([
                    'country', 'state', 'timezone', 'currency',
                ]));
                if (! empty($orgSync)) {
                    $organization->fill($orgSync);
                }

                $typeMap = [
                    'country' => 'string',
                    'state' => 'string',
                    'timezone' => 'string',
                    'currency' => 'string',
                    'date_format' => 'string',
                    'time_format' => 'string',
                    'financial_year_start_month' => 'integer',
                ];
                $this->upsertGroup($organization->id, 'regional', $data['regional'], $typeMap);
            }

            if (isset($data['preferences']) && is_array($data['preferences'])) {
                $typeMap = [
                    'default_pagination_size' => 'integer',
                    'app_display_name' => 'string',
                    'theme' => 'string',
                ];
                $this->upsertGroup($organization->id, 'preferences', $data['preferences'], $typeMap);
            }

            if ($organization->isDirty()) {
                $organization->save();
            }
        });

        $new = $this->getForOrganization($organization->fresh());

        return ['old' => $old, 'new' => $new];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $typeMap
     */
    private function upsertGroup(int $organizationId, string $group, array $values, array $typeMap): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, $typeMap)) {
                continue;
            }

            $type = $typeMap[$key];
            $encoded = match ($type) {
                'boolean' => $value ? '1' : '0',
                'json' => json_encode($value),
                default => $value !== null ? (string) $value : null,
            };

            Setting::query()->updateOrCreate(
                [
                    'organization_id' => $organizationId,
                    'group' => $group,
                    'key' => $key,
                ],
                [
                    'value' => $encoded,
                    'type' => $type,
                ]
            );
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Setting>|null  $items
     * @return array<string, mixed>
     */
    private function groupValues($items): array
    {
        if (! $items) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $result[$item->key] = $item->typedValue();
        }

        return $result;
    }
}
