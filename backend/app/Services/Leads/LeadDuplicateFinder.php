<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class LeadDuplicateFinder
{
    private const PHONES = ['phone', 'alternate_phone', 'whatsapp_number'];

    public function __construct(private readonly LeadAccess $access) {}

    /**
     * Every match in the organization, archived leads included. Callers must not expose
     * these directly: use describe() to remove leads the person may not see.
     *
     * @param array<string, mixed> $data
     * @return Collection<int, Lead>
     */
    public function find(array $data, int $organizationId, ?int $exceptId = null): Collection
    {
        $country = $this->country($data, $organizationId);
        $email = LeadNormalizer::email($data['email'] ?? null);
        $phones = $this->phones($data, $country);
        $external = $data['external_lead_id'] ?? null;
        if (! $email && ! $phones && ! $external) {
            return new Collection();
        }

        $candidates = Lead::query()->where('organization_id', $organizationId)
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->where(function (Builder $q) use ($email, $phones, $external, $data): void {
                if ($email) {
                    $q->orWhere('normalized_email', $email);
                }
                if ($external) {
                    $q->orWhere(fn (Builder $e) => $e->where('external_lead_id', $external)->where('external_source', $data['external_source'] ?? null));
                }
                if ($phones) {
                    $q->orWhereIn('normalized_phone', $phones);
                    foreach (['alternate_phone', 'whatsapp_number'] as $column) {
                        foreach ($phones as $phone) {
                            $q->orWhereRaw("REGEXP_REPLACE({$column}, '[^0-9]', '') LIKE ?", ['%'.substr(ltrim($phone, '+'), -8)]);
                        }
                    }
                }
            })->orderBy('id')->limit(50)->get();

        // The secondary-number test above is deliberately loose; confirm it on the full number.
        return $candidates->filter(fn (Lead $lead) => ($email && $lead->normalized_email === $email)
            || ($external && $lead->external_lead_id === $external && $lead->external_source === ($data['external_source'] ?? null))
            || array_intersect($phones, $this->phones($lead->only([...self::PHONES, 'country_code']), $lead->country_code ?: $country)))->values();
    }

    /** @return array{matches: list<array<string, mixed>>, restricted_count: int} */
    public function describe(Collection $matches, User $actor, int $organizationId): array
    {
        [$visible, $restricted] = $matches->partition(fn (Lead $lead) => $this->access->canSee($actor, $lead, $organizationId));

        return [
            'matches' => $visible->take(10)->map(fn (Lead $lead) => [
                ...$lead->only(['id', 'lead_number', 'display_name', 'company_name', 'email', 'phone']), 'archived' => $lead->archived_at !== null,
            ])->values()->all(),
            'restricted_count' => $restricted->count(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public function phones(array $data, ?string $country): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $key) => LeadNormalizer::phone($data[$key] ?? null, $country), self::PHONES,
        ))));
    }

    /** @param array<string, mixed> $data */
    public function country(array $data, int $organizationId): string
    {
        return $data['country_code'] ?? null ?: (Organization::query()->whereKey($organizationId)->value('country') ?: 'IN');
    }
}
