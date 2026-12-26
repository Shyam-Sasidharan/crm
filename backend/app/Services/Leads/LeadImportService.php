<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadImportError;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadSourceMetadata;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class LeadImportService
{
    /** Lead columns a file may fill, with their maximum length. Nothing outside these lists can ever be written. */
    private const TEXT = ['display_name' => 240, 'first_name' => 120, 'last_name' => 120, 'company_name' => 180, 'designation' => 160, 'email' => 255, 'phone' => 50,
        'alternate_phone' => 50, 'whatsapp_number' => 50, 'website' => 255, 'business_type' => 120, 'industry' => 120, 'address' => 5000, 'city' => 120, 'state' => 120,
        'country_code' => 2, 'postal_code' => 30, 'requirement_summary' => 10000, 'decision_maker' => 180, 'external_lead_id' => 180];
    private const OTHER = ['priority', 'interest_level', 'estimated_budget_min', 'estimated_budget_max', 'budget_currency', 'expected_start_date', 'expected_completion_date'];
    private const METADATA = ['platform', 'campaign_id', 'campaign_name', 'ad_set_id', 'ad_set_name', 'ad_id', 'ad_name', 'form_id', 'form_name', 'original_submission_at',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'is_organic'];
    private const SPECIAL = ['lead_source_name', 'lead_status_name', 'interest_names', 'custom_requirement'];

    private const ALIASES = ['full_name' => 'display_name', 'name' => 'display_name', 'lead name' => 'display_name', 'phone_number' => 'phone', 'mobile' => 'phone', 'mobile number' => 'phone',
        'whatsapp' => 'whatsapp_number', 'company' => 'company_name', 'country' => 'country_code', 'id' => 'external_lead_id', 'lead_id' => 'external_lead_id',
        'created_time' => 'original_submission_at', 'adset_id' => 'ad_set_id', 'adset_name' => 'ad_set_name', 'lead_source' => 'lead_source_name', 'source' => 'lead_source_name',
        'lead_status' => 'lead_status_name', 'status' => 'lead_status_name', 'interests' => 'interest_names', 'requirement' => 'requirement_summary', 'requirements' => 'requirement_summary',
        'job_title' => 'designation', 'province' => 'state', 'zip_code' => 'postal_code', 'post_code' => 'postal_code'];

    /** Meta marks each identifier with its type. The mark is removed only from the matching column. */
    private const META_PREFIXES = ['external_lead_id' => 'l', 'ad_id' => 'ag', 'ad_set_id' => 'as', 'campaign_id' => 'c', 'form_id' => 'f',
        'phone' => 'p', 'alternate_phone' => 'p', 'whatsapp_number' => 'p', 'postal_code' => 'z'];

    public function __construct(private readonly LeadAccess $access, private readonly LeadService $leads) {}

    /** @return list<string> */
    public static function targets(): array
    {
        return [...array_keys(self::TEXT), ...self::OTHER, ...self::METADATA, ...self::SPECIAL];
    }

    /** @param list<string> $headers @return array<string, string> */
    public function suggest(array $headers): array
    {
        $meta = $this->isMeta($headers);
        $map = [];
        foreach ($headers as $header) {
            $key = str_replace([' ', '-'], '_', $header);
            $target = self::ALIASES[$header] ?? self::ALIASES[$key] ?? (in_array($key, self::targets(), true) ? $key : null)
                ?? ($meta ? 'custom_requirement' : null); // Remaining Meta columns are the questions on the form.
            if ($target && ($target === 'custom_requirement' || ! in_array($target, $map, true))) {
                $map[$header] = $target;
            }
        }

        return $map;
    }

    /** @param array<string, mixed> $mapping @param list<string> $headers @return array<string, string> */
    public function checkedMapping(array $mapping, array $headers): array
    {
        $clean = [];
        foreach ($mapping as $header => $target) {
            if ($target === null || $target === '') {
                continue;
            }
            if (! in_array((string) $header, $headers, true) || ! in_array($target, self::targets(), true)) {
                throw ValidationException::withMessages(['mapping' => 'The column mapping contains an unknown column or field.']);
            }
            if ($target !== 'custom_requirement' && in_array($target, $clean, true)) {
                throw ValidationException::withMessages(['mapping' => "Only one column can be mapped to {$target}."]);
            }
            $clean[(string) $header] = $target;
        }

        return $clean;
    }

    /**
     * @param array{headers: list<string>, rows: array<int, array<string, string>>} $file
     * @param array<string, string> $mapping
     * @return array{valid: int, invalid: int, duplicates: int, errors: list<array{row: int, error: string}>, prepared: list<array<string, mixed>>}
     */
    public function check(array $file, array $mapping, int $org): array
    {
        $lookups = $this->lookups($org);
        $index = $this->index($org, $lookups['country']);
        $result = ['valid' => 0, 'invalid' => 0, 'duplicates' => 0, 'errors' => [], 'prepared' => []];
        foreach ($file['rows'] as $number => $row) {
            [$lead, $error] = $this->prepare($row, $mapping, $file['headers'], $lookups);
            if ($error) {
                $result['invalid']++;
                $result['errors'][] = ['row' => $number, 'error' => $error];
                continue;
            }
            $result['valid']++;
            if ($this->match($lead, $index) !== null) {
                $result['duplicates']++;
            }
            $this->remember($index, $lead, 0);
            if (count($result['prepared']) < 10) {
                $result['prepared'][] = ['row' => $number, ...array_filter([...$lead['fields'], ...$lead['metadata'], 'lead_source' => $lead['source_name']], fn ($v) => $v !== null && $v !== '')];
            }
        }

        return $result;
    }

    /**
     * All rows are written in one transaction: if the import fails, nothing is kept.
     *
     * @param array{headers: list<string>, rows: array<int, array<string, string>>} $file
     * @param array<string, string> $mapping
     * @return array{imported: int, updated: int, skipped: int, failed: int}
     */
    public function run(LeadImportBatch $batch, array $file, array $mapping, string $policy, User $actor): array
    {
        $org = (int) $batch->organization_id;

        return DB::transaction(function () use ($batch, $file, $mapping, $policy, $actor, $org): array {
            Organization::query()->whereKey($org)->lockForUpdate()->firstOrFail();
            $lookups = $this->lookups($org);
            $index = $this->index($org, $lookups['country']);
            [, $year, $sequence] = explode('-', $this->leads->nextNumber($org));
            $counts = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
            $problems = [];
            $problem = function (string $kind, int $rowNumber, string $message, array $row) use (&$counts, &$problems, $batch, $org): void {
                $counts[$kind]++;
                $problems[] = ['organization_id' => $org, 'import_batch_id' => $batch->id, 'row_number' => $rowNumber, 'error_message' => $message,
                    'sanitized_row_data' => json_encode(array_map(fn ($v) => mb_substr(strip_tags((string) $v), 0, 500), $row), JSON_INVALID_UTF8_SUBSTITUTE), 'created_at' => now()];
            };

            foreach ($file['rows'] as $rowNumber => $row) {
                [$lead, $error] = $this->prepare($row, $mapping, $file['headers'], $lookups);
                if ($error) {
                    $problem('failed', $rowNumber, $error, $row);
                    continue;
                }
                $existingId = $this->match($lead, $index, $sameExternal);
                if ($existingId && ($policy === 'skip' || ($policy === 'create' && $sameExternal))) {
                    $problem('skipped', $rowNumber, $sameExternal ? 'Skipped: this external lead ID was already imported.' : 'Skipped: a lead with the same contact details exists.', $row);
                    continue;
                }
                if ($existingId && $policy === 'update') {
                    $existing = Lead::query()->whereKey($existingId)->lockForUpdate()->firstOrFail();
                    if (! $this->access->canSee($actor, $existing, $org)) {
                        $problem('skipped', $rowNumber, 'Skipped: a matching lead exists that you cannot change.', $row);
                        continue;
                    }
                    if ($existing->archived_at !== null) {
                        $problem('skipped', $rowNumber, 'Skipped: the matching lead is archived.', $row);
                        continue;
                    }
                    // Blank cells never erase stored values, and the original external ID is kept.
                    $values = array_filter($lead['fields'], fn ($v) => $v !== null && $v !== '');
                    if ($existing->external_lead_id) {
                        unset($values['external_lead_id'], $values['external_source']);
                    }
                    $merged = [...$existing->only($existing->getFillable()), ...$values];
                    if ($rangeError = $this->rangeError($merged)) {
                        $problem('failed', $rowNumber, $rangeError, $row);
                        continue;
                    }
                    $existing->fill([...$values, ...$this->normalized($merged, $lookups['country']), 'updated_by' => $actor->id])->save();
                    $this->saveRelated($existing, $lead, $org);
                    $this->remember($index, $lead, $existing->id);
                    $counts['updated']++;
                    continue;
                }
                $created = Lead::query()->create([...$lead['fields'], ...$this->normalized($lead['fields'], $lookups['country']), 'organization_id' => $org, 'lead_number' => sprintf('LD-%s-%06d', $year, $sequence++),
                    'lead_source_id' => $lead['source_id'], 'lead_status_id' => $lead['status_id'], 'created_by' => $actor->id, 'updated_by' => $actor->id]);
                $this->saveRelated($created, $lead, $org);
                $this->remember($index, $lead, $created->id);
                $counts['imported']++;
            }
            foreach (array_chunk($problems, 500) as $chunk) {
                LeadImportError::query()->insert($chunk);
            }

            return $counts;
        });
    }

    /** @param list<string> $headers */
    private function isMeta(array $headers): bool
    {
        return count(array_intersect($headers, ['ad_id', 'adset_id', 'campaign_id', 'form_id', 'is_organic', 'platform'])) >= 3;
    }

    /** @return array<string, mixed> */
    private function lookups(int $org): array
    {
        $byName = fn (string $model) => $model::query()->where('organization_id', $org)->where('is_active', true)->orderBy('sort_order')->get()->keyBy(fn ($item) => mb_strtolower($item->name));

        return ['sources' => $byName(LeadSource::class), 'statuses' => $byName(LeadStatus::class), 'interests' => $byName(LeadInterest::class),
            'default_status' => LeadStatus::query()->where('organization_id', $org)->where('is_default', true)->firstOrFail(),
            'country' => Organization::query()->whereKey($org)->value('country') ?: 'IN', 'timezone' => $this->access->timezone($org)];
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $mapping
     * @param list<string> $headers
     * @param array<string, mixed> $lookups
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    private function prepare(array $row, array $mapping, array $headers, array $lookups): array
    {
        $v = $questions = [];
        foreach ($mapping as $header => $target) {
            $value = trim($row[$header] ?? '');
            if (isset(self::META_PREFIXES[$target])) {
                $value = preg_replace('/^'.self::META_PREFIXES[$target].':(?=\S)/', '', $value);
            }
            // Undo the quote that our own export puts in front of text beginning with a formula character.
            $value = preg_replace("/^'(?=[=+\\-@])/", '', $value);
            if ($target === 'custom_requirement') {
                if ($value !== '') {
                    $questions[] = ucfirst(trim(str_replace('_', ' ', rtrim($header, '?')))).': '.str_replace('_', ' ', $value);
                }
            } else {
                $v[$target] = $value === '' ? null : $value;
            }
        }
        $meta = $this->isMeta($headers);

        $fields = [];
        foreach (self::TEXT as $key => $length) {
            if (! array_key_exists($key, $v)) {
                continue;
            }
            $fields[$key] = $v[$key];
            if (mb_strlen((string) $v[$key]) > $length) {
                return [null, $key === 'country_code' ? 'Country must be a two-letter code such as IN.' : "The {$key} value is longer than {$length} characters."];
            }
        }
        $fields['display_name'] = $v['display_name'] ?? (trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')) ?: ($v['company_name'] ?? null));
        if (! $fields['display_name']) {
            return [null, 'A name or company is required.'];
        }
        if (! array_filter([$v['email'] ?? null, $v['phone'] ?? null, $v['alternate_phone'] ?? null, $v['whatsapp_number'] ?? null])) {
            return [null, 'An email or phone is required.'];
        }
        if (isset($v['email']) && ! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            return [null, 'Invalid email address.'];
        }
        foreach (['phone', 'alternate_phone', 'whatsapp_number'] as $key) {
            if (isset($v[$key]) && ! LeadNormalizer::isPlausiblePhone($v[$key])) {
                return [null, 'Invalid phone number.'];
            }
        }
        if (isset($v['website']) && ! preg_match('#^https?://[^\s]+\.[^\s]+$#i', $v['website'])) {
            return [null, 'The website must start with http:// or https://.'];
        }
        if (isset($v['country_code'])) {
            if (! preg_match('/^[A-Za-z]{2}$/', $v['country_code'])) {
                return [null, 'Country must be a two-letter code such as IN.'];
            }
            $fields['country_code'] = strtoupper($v['country_code']);
        }
        foreach (['priority' => ['low', 'medium', 'high', 'urgent'], 'interest_level' => ['cold', 'warm', 'hot', 'unknown']] as $key => $allowed) {
            if (isset($v[$key])) {
                $fields[$key] = strtolower($v[$key]);
                if (! in_array($fields[$key], $allowed, true)) {
                    return [null, "Unknown {$key} \"{$v[$key]}\"."];
                }
            }
        }
        foreach (['estimated_budget_min', 'estimated_budget_max'] as $key) {
            if (isset($v[$key])) {
                $fields[$key] = str_replace([',', ' '], '', $v[$key]);
                if (! is_numeric($fields[$key]) || $fields[$key] < 0 || $fields[$key] >= 1e13) {
                    return [null, 'The budget must be a positive number.'];
                }
            }
        }
        if (isset($v['budget_currency'])) {
            if (! preg_match('/^[A-Za-z]{3}$/', $v['budget_currency'])) {
                return [null, 'The currency must be a three-letter code such as INR.'];
            }
            $fields['budget_currency'] = strtoupper($v['budget_currency']);
        }
        foreach (['expected_start_date', 'expected_completion_date'] as $key) {
            if (isset($v[$key])) {
                $date = $this->date($v[$key], $lookups['timezone']);
                if (! $date) {
                    return [null, "The {$key} value is not a date."];
                }
                $fields[$key] = $date->toDateString();
            }
        }
        if ($error = $this->rangeError($fields)) {
            return [null, $error];
        }
        if ($questions) {
            $fields['requirement_summary'] = mb_substr(trim(($fields['requirement_summary'] ?? '')."\n".implode("\n", $questions)), 0, 10000);
        }

        $metadata = array_filter(array_intersect_key($v, array_flip(self::METADATA)), fn ($value) => $value !== null);
        foreach ($metadata as $key => $value) {
            if ($key !== 'original_submission_at') {
                $metadata[$key] = mb_substr($value, 0, $key === 'platform' ? 80 : 180);
            }
        }
        $raw = array_filter(['created_time' => $v['original_submission_at'] ?? null, 'lead_status' => $v['lead_status_name'] ?? null, 'platform' => $v['platform'] ?? null]);
        if (isset($metadata['original_submission_at'])) {
            $submitted = $this->date($metadata['original_submission_at'], $lookups['timezone']);
            if (! $submitted) {
                return [null, 'The submission time is not a date.'];
            }
            $metadata['original_submission_at'] = $submitted->utc()->toDateTimeString();
        }
        if (isset($metadata['platform'])) {
            $metadata['platform'] = ['fb' => 'facebook', 'ig' => 'instagram', 'msg' => 'messenger', 'an' => 'audience_network'][strtolower($metadata['platform'])] ?? strtolower($metadata['platform']);
        }
        $organic = isset($metadata['is_organic']) ? in_array(strtolower($metadata['is_organic']), ['true', '1', 'yes'], true) : null;
        unset($metadata['is_organic']);
        if ($organic !== null) {
            $metadata['attribution_type'] = $organic ? 'organic' : 'paid';
        }
        if ($metadata) {
            $metadata['sanitized_metadata'] = $raw;
        }
        if (! empty($fields['external_lead_id'])) {
            $fields['external_source'] = $meta ? 'meta' : 'import';
        }

        $source = $this->source($v['lead_source_name'] ?? null, $meta, $metadata['platform'] ?? null, (bool) $organic, $lookups);
        if (! $source) {
            return [null, 'Unknown or inactive lead source "'.mb_substr((string) ($v['lead_source_name'] ?? ''), 0, 80).'".'];
        }
        $statusName = mb_strtolower((string) ($v['lead_status_name'] ?? ''));
        // Meta's own statuses, such as CREATED, describe its form and mean a new lead here.
        $status = $statusName === '' || $statusName === 'created' ? $lookups['default_status'] : ($lookups['statuses'][$statusName] ?? ($meta ? $lookups['default_status'] : null));
        if (! $status) {
            return [null, 'Unknown or inactive lead status "'.mb_substr((string) $v['lead_status_name'], 0, 80).'".'];
        }
        if ($status->lifecycle_category === 'disqualified') {
            return [null, 'Disqualified leads need a reason and cannot be imported with that status.'];
        }
        $interests = [];
        foreach (array_filter(array_map('trim', preg_split('/[,;|]/', (string) ($v['interest_names'] ?? '')))) as $name) {
            $interest = $lookups['interests'][mb_strtolower($name)] ?? null;
            if (! $interest) {
                return [null, 'Unknown or inactive interest "'.mb_substr($name, 0, 80).'".'];
            }
            $interests[] = $interest->id;
        }
        $country = $fields['country_code'] ?? null ?: $lookups['country'];

        return [['fields' => $fields, 'metadata' => $metadata, 'source_id' => $source->id, 'source_name' => $source->name, 'status_id' => $status->id, 'interests' => array_unique($interests),
            'email' => LeadNormalizer::email($fields['email'] ?? null),
            'phones' => $this->phones($fields, $country)], null];
    }

    /** @param array<string, mixed> $lookups */
    private function source(?string $name, bool $meta, ?string $platform, bool $organic, array $lookups): ?LeadSource
    {
        if ($name !== null) {
            return $lookups['sources'][mb_strtolower($name)] ?? null;
        }
        $candidates = $meta
            ? [($platform === 'instagram' ? 'instagram ' : 'facebook ').($organic ? 'organic' : 'ads'), 'meta lead forms']
            : ['excel import', 'manual entry'];
        foreach ([...($meta && ! $platform ? ['meta lead forms'] : []), ...$candidates] as $candidate) {
            if (isset($lookups['sources'][$candidate])) {
                return $lookups['sources'][$candidate];
            }
        }

        return $lookups['sources']->first();
    }

    private function date(string $value, string $timezone): ?CarbonImmutable
    {
        try {
            // XLSX stores dates as day numbers.
            if (is_numeric($value)) {
                return $value > 20000 && $value < 80000 ? CarbonImmutable::parse(Date::excelToDateTimeObject((float) $value)->format('Y-m-d H:i:s'), $timezone) : null;
            }
            if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1], 0, 0, 0, $timezone) : null;
            }

            return preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? CarbonImmutable::parse($value, $timezone) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $f */
    private function rangeError(array $f): ?string
    {
        if (isset($f['estimated_budget_min'], $f['estimated_budget_max']) && (float) $f['estimated_budget_max'] < (float) $f['estimated_budget_min']) {
            return 'The maximum budget is below the minimum.';
        }
        if (isset($f['expected_start_date'], $f['expected_completion_date']) && strtotime((string) $f['expected_completion_date']) < strtotime((string) $f['expected_start_date'])) {
            return 'The completion date is before the start date.';
        }

        return null;
    }

    /** @param array<string, mixed> $fields @return list<string> */
    private function phones(array $fields, string $country): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $key) => LeadNormalizer::phone($fields[$key] ?? null, $country), ['phone', 'alternate_phone', 'whatsapp_number']))));
    }

    /** @param array<string, mixed> $fields @return array<string, ?string> */
    private function normalized(array $fields, string $country): array
    {
        return ['normalized_email' => LeadNormalizer::email($fields['email'] ?? null), 'normalized_phone' => LeadNormalizer::phone($fields['phone'] ?? null, $fields['country_code'] ?? null ?: $country)];
    }

    /** One pass over the organization's identifiers instead of a query per row. @return array<string, array<string, int>> */
    private function index(int $org, string $country): array
    {
        $index = ['email' => [], 'phone' => [], 'external' => []];
        foreach (Lead::query()->where('organization_id', $org)->toBase()->orderBy('id')
            ->select(['id', 'normalized_email', 'phone', 'alternate_phone', 'whatsapp_number', 'country_code', 'external_source', 'external_lead_id'])->cursor() as $row) {
            $row = (array) $row;
            $this->remember($index, ['email' => $row['normalized_email'], 'phones' => $this->phones($row, $row['country_code'] ?: $country), 'fields' => $row], (int) $row['id']);
        }

        return $index;
    }

    /** @param array<string, array<string, int>> $index @param array<string, mixed> $lead */
    private function remember(array &$index, array $lead, int $id): void
    {
        if ($lead['email']) {
            $index['email'][$lead['email']] ??= $id;
        }
        foreach ($lead['phones'] as $phone) {
            $index['phone'][$phone] ??= $id;
        }
        if (! empty($lead['fields']['external_lead_id'])) {
            $index['external'][$lead['fields']['external_source'].'|'.$lead['fields']['external_lead_id']] ??= $id;
        }
    }

    /**
     * Returns the matching lead id, or null. While a file is only being checked, a match with an earlier row is 0.
     *
     * @param array<string, mixed> $lead
     * @param array<string, array<string, int>> $index
     */
    private function match(array $lead, array $index, ?bool &$sameExternal = null): ?int
    {
        $external = $index['external'][($lead['fields']['external_source'] ?? '').'|'.($lead['fields']['external_lead_id'] ?? '')] ?? null;
        $sameExternal = $external !== null;
        if ($external !== null) {
            return $external;
        }
        if ($lead['email'] && isset($index['email'][$lead['email']])) {
            return $index['email'][$lead['email']];
        }
        foreach ($lead['phones'] as $phone) {
            if (isset($index['phone'][$phone])) {
                return $index['phone'][$phone];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $lead */
    private function saveRelated(Lead $model, array $lead, int $org): void
    {
        if ($lead['metadata']) {
            LeadSourceMetadata::query()->updateOrCreate(['lead_id' => $model->id], [...$lead['metadata'], 'organization_id' => $org]);
        }
        if ($lead['interests']) {
            $model->interests()->syncWithoutDetaching(array_fill_keys($lead['interests'], ['organization_id' => $org]));
        }
    }
}
