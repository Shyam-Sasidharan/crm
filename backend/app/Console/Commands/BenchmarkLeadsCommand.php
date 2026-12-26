<?php

namespace App\Console\Commands;

use App\Actions\CreateOrganizationAction;
use App\Enums\UserStatus;
use App\Models\Lead;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\IsolatedDatabase;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Times the real lead endpoints inside this process: routing, middleware, permissions, controllers, services, SQL and
 * response building are included, the network and web server are not. Each dataset lives in its own synthetic
 * organization inside one transaction that is always rolled back, so nothing is kept.
 */
class BenchmarkLeadsCommand extends Command
{
    protected $signature = 'crm:benchmark-leads {--size=* : Dataset sizes (default 100, 1000, 10000)} {--samples=30 : Timed runs of each read} {--output= : Also write the JSON result to this file}';

    protected $description = 'Benchmark the lead endpoints with synthetic data on crm_e2e_testing only.';

    private const TABLES = ['organizations', 'users', 'leads', 'lead_assignments', 'lead_contact_outcomes', 'lead_import_batches', 'lead_import_errors', 'audit_logs'];

    private int $queries = 0;

    public function handle(): int
    {
        if (! IsolatedDatabase::isBrowserDatabase()) {
            $this->error('Requires APP_ENV=testing and MySQL database crm_e2e_testing.');

            return self::FAILURE;
        }
        DB::listen(function (): void { $this->queries++; });
        $before = $this->counts();
        $files = Storage::disk('local')->files('imports');
        $samples = max(1, (int) $this->option('samples'));
        $results = [];
        foreach ($this->option('size') ?: [100, 1000, 10000] as $size) {
            DB::beginTransaction();
            try {
                $results[] = $this->dataset((int) $size, $samples);
            } finally {
                DB::rollBack();
            }
        }
        $clean = $before === $this->counts() && $files === Storage::disk('local')->files('imports');
        $report = json_encode([
            'measured' => 'In-process endpoint calls. The network and web server are not included.',
            'environment' => ['php' => PHP_VERSION, 'database' => DB::selectOne('SELECT VERSION() v')->v, 'os' => PHP_OS_FAMILY.' '.php_uname('r'), 'memory_limit' => ini_get('memory_limit')],
            'method' => "One untimed warm-up, then {$samples} timed runs per read. Median of the middle values, P95 by nearest rank. Export: 3 runs. Import: 1 run.",
            'finished_at' => now()->toIso8601String(), 'results' => $results, 'row_counts_and_files_unchanged' => $clean,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if ($this->option('output')) {
            file_put_contents($this->option('output'), $report."\n");
        }
        $this->line($report);

        return $clean ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, mixed> */
    private function dataset(int $size, int $samples): array
    {
        $org = app(CreateOrganizationAction::class)->execute(['name' => 'Benchmark '.Str::random(10)]);
        $manager = $this->person($org, 'Sales Manager');
        $staff = array_map(fn () => $this->person($org, 'Sales Executive'), range(1, 5));
        $expected = $this->fill($org, $manager, $staff, $size);
        $id = Lead::query()->where('organization_id', $org->id)->max('id');
        $filter = 'country_code=IN&state=Kerala&priority=high&budget_min=20000&budget_currency=INR';
        $reads = [
            'list' => ['/leads', $manager, $size], 'list_last_page' => ['/leads?page='.(int) ceil($size / 20), $manager, $size],
            'search_name' => ['/leads?search=Person%207', $manager, $expected['search']], 'filters_combined' => ["/leads?{$filter}", $manager, $expected['filter']],
            'sorted_by_priority' => ['/leads?sort=priority&direction=desc', $manager, $size],
            'list_assigned_only' => ['/leads', $staff[0], $expected['assigned']], 'details' => ["/leads/{$id}", $manager, null], 'history' => ["/leads/{$id}/history", $manager, null],
            'dashboard_with_staff' => ['/leads/dashboard/summary', $manager, $size],
        ];
        $result = ['leads' => $size, 'reads' => []];
        foreach ($reads as $name => [$path, $actor, $total]) {
            $body = json_decode($this->visit($actor, 'GET', $path)->getContent(), true);
            $found = $body['meta']['total'] ?? $body['data']['metrics']['total_active'] ?? null;
            if ($total !== null && $found !== $total) {
                throw new RuntimeException("{$name} matched {$found} leads, expected {$total}.");
            }
            $result['reads'][$name] = ['matched' => $found, ...$this->measure(fn () => $this->visit($actor, 'GET', $path), $samples)];
        }
        foreach (['csv', 'xlsx'] as $format) {
            $bytes = 0;
            $result['export'][$format] = $this->measure(function () use ($manager, $format, &$bytes): void { $bytes = strlen($this->download($manager, "/leads/export?format={$format}")); }, 3);
            $result['export'][$format] += ['rows' => $size, 'file_kb' => round($bytes / 1024, 1)];
        }
        foreach (['csv', 'xlsx'] as $format) {
            $result['import'][$format] = $this->import($format, $size);
        }

        return $result;
    }

    /** Imports a fresh file into an organization that already holds as many leads, so duplicate checks have work to do. @return array<string, mixed> */
    private function import(string $format, int $size): array
    {
        $org = app(CreateOrganizationAction::class)->execute(['name' => 'Benchmark import '.Str::random(10)]);
        $manager = $this->person($org, 'Sales Manager');
        $this->fill($org, $manager, [$manager], $size);
        $headers = ['full_name', 'email', 'phone_number', 'company_name', 'city', 'state', 'country_code', 'lead_source', 'external_lead_id', 'requirement_summary'];
        // Every tenth row repeats a stored lead and every twentieth has no contact details.
        $rows = (function () use ($size) {
            for ($i = 1; $i <= $size; $i++) {
                yield match (true) {
                    $i % 20 === 0 => ["Import {$i}", '', '', '', '', '', '', '', '', ''],
                    $i % 10 === 0 => ["Import {$i}", "bench-{$i}@example.test", '', '', '', '', '', '', '', ''],
                    default => ["Import {$i}", "import-{$i}@example.test", '+918'.str_pad((string) $i, 9, '0', STR_PAD_LEFT), "Company {$i}", 'Kochi', 'Kerala', 'IN', 'Website Enquiry', "00{$i}", "Requirement {$i}"],
                };
            }
        })();
        $path = tempnam(sys_get_temp_dir(), 'bench');
        try {
            $writer = app(\App\Services\Leads\LeadSpreadsheetWriter::class)->stream('bench', $format, $headers, $rows);
            file_put_contents($path, $this->capture($writer));
            $upload = new UploadedFile($path, "bench.{$format}", null, null, true);
            $preview = null;
            $previewTime = $this->measure(function () use ($manager, $upload, &$preview): void { $preview = $this->visit($manager, 'POST', '/leads/import/preview', files: ['file' => $upload]); }, 1, warm: false);
            $batch = json_decode($preview->getContent(), true)['data'];
            $done = null;
            $confirmTime = $this->measure(function () use ($manager, $batch, &$done): void { $done = $this->visit($manager, 'POST', '/leads/import/confirm', ['batch_id' => $batch['batch_id'], 'duplicate_policy' => 'skip']); }, 1, warm: false);
            $counts = array_diff_key(json_decode($done->getContent(), true)['data'], ['batch_id' => 0]);
            $invalid = intdiv($size, 20);
            $skipped = intdiv($size, 10) - $invalid;
            if ($counts !== ['imported' => $size - $invalid - $skipped, 'updated' => 0, 'skipped' => $skipped, 'failed' => $invalid]) {
                throw new RuntimeException("{$format} import gave unexpected results: ".json_encode($counts));
            }

            return ['rows' => $size, 'file_kb' => round(filesize($path) / 1024, 1), 'preview' => $previewTime, 'confirm' => $confirmTime, ...$counts];
        } finally {
            @unlink($path);
        }
    }

    /** @param list<User> $staff @return array{search: int, filter: int, assigned: int} */
    private function fill(Organization $org, User $manager, array $staff, int $size): array
    {
        $sources = LeadSource::query()->where('organization_id', $org->id)->pluck('id')->all();
        $statuses = LeadStatus::query()->where('organization_id', $org->id)->pluck('id')->all();
        $interests = LeadInterest::query()->where('organization_id', $org->id)->pluck('id')->all();
        $places = [['IN', 'Kerala', 'Kochi'], ['IN', 'Karnataka', 'Bengaluru'], ['IN', 'Tamil Nadu', 'Chennai'], ['AE', 'Dubai', 'Dubai'], ['IN', 'Maharashtra', 'Mumbai']];
        $priorities = ['low', 'medium', 'high', 'urgent'];
        $expected = ['search' => 0, 'filter' => 0, 'assigned' => 0];
        foreach (array_chunk(range(1, $size), 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $i) {
                [$country, $state, $city] = $places[$i % 5];
                $priority = $priorities[intdiv($i, 5) % 4];
                $assignee = $i % 6 === 0 ? null : $staff[$i % count($staff)]->id;
                $min = 5000 * ($i % 11 + 1);
                $max = $min * 2;
                $created = now()->subMinutes($i * 25);
                $contacted = $i % 3 ? $created->copy()->addMinutes(20) : null;
                $email = "bench-{$i}@example.test";
                $mobile = '+917'.str_pad((string) $i, 9, '0', STR_PAD_LEFT);
                $rows[] = ['organization_id' => $org->id, 'lead_number' => sprintf('LD-%s-%06d', now()->year, $i), 'display_name' => "Person {$i}", 'company_name' => "Company {$i}",
                    'email' => $email, 'normalized_email' => $email, 'phone' => $mobile, 'normalized_phone' => $mobile, 'country_code' => $country, 'state' => $state, 'city' => $city,
                    'lead_source_id' => $sources[$i % count($sources)], 'lead_status_id' => $statuses[$i % count($statuses)], 'priority' => $priority,
                    'interest_level' => ['cold', 'warm', 'hot', 'unknown'][$i % 4], 'qualification_score' => $i % 101, 'requirement_summary' => "Requirement {$i}", 'estimated_budget_min' => $min,
                    'estimated_budget_max' => $max, 'budget_currency' => $country === 'IN' ? 'INR' : 'AED', 'assigned_to' => $assignee, 'created_by' => $manager->id,
                    'first_contacted_at' => $contacted, 'last_contacted_at' => $contacted, 'created_at' => $created, 'updated_at' => $created];
                $expected['search'] += (int) str_contains("Person {$i}", 'Person 7');
                $expected['filter'] += (int) ($state === 'Kerala' && $priority === 'high' && $max >= 20000);
                $expected['assigned'] += (int) ($assignee === $staff[0]->id);
            }
            DB::table('leads')->insert($rows);
        }
        $pivot = $assigned = $contacts = [];
        foreach (Lead::query()->where('organization_id', $org->id)->orderBy('id')->get(['id', 'assigned_to', 'last_contacted_at']) as $n => $lead) {
            $pivot[] = ['organization_id' => $org->id, 'lead_id' => $lead->id, 'lead_interest_id' => $interests[$n % count($interests)]];
            if ($lead->assigned_to) {
                $assigned[] = ['organization_id' => $org->id, 'lead_id' => $lead->id, 'assigned_user_id' => $lead->assigned_to, 'assigned_by' => $manager->id, 'assigned_at' => now()];
            }
            if ($lead->last_contacted_at) {
                $contacts[] = ['organization_id' => $org->id, 'lead_id' => $lead->id, 'user_id' => $lead->assigned_to ?? $manager->id, 'outcome' => 'interested', 'contacted_at' => $lead->last_contacted_at];
            }
        }
        foreach (['lead_interest_assignments' => $pivot, 'lead_assignments' => $assigned, 'lead_contact_outcomes' => $contacts] as $table => $rows) {
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        return $expected;
    }

    private function person(Organization $org, string $role): User
    {
        $user = User::query()->create(['name' => 'Benchmark '.Str::random(6), 'email' => Str::lower(Str::random(16)).'@example.test', 'organization_id' => $org->id,
            'password' => Str::random(40), 'status' => UserStatus::Active, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function visit(User $actor, string $method, string $path, array $data = [], array $files = []): \Symfony\Component\HttpFoundation\Response
    {
        Auth::guard('sanctum')->setUser($actor->withoutRelations());
        $request = Request::create('/api/v1'.$path, $method, $data, files: $files, server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1']);
        $response = app()->handle($request);
        if (! $response->isSuccessful()) {
            throw new RuntimeException("{$method} {$path} returned {$response->getStatusCode()}: ".Str::limit((string) $response->getContent(), 300));
        }

        return $response;
    }

    private function download(User $actor, string $path): string
    {
        return $this->capture($this->visit($actor, 'GET', $path));
    }

    private function capture(StreamedResponse|\Symfony\Component\HttpFoundation\Response $response): string
    {
        ob_start();
        try {
            $response->sendContent();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array{samples: int, median_ms: float, p95_ms: float, queries: int, peak_extra_mb: float} */
    private function measure(callable $run, int $samples, bool $warm = true): array
    {
        if ($warm) {
            $run();
        }
        gc_collect_cycles();
        $base = memory_get_usage();
        memory_reset_peak_usage();
        $times = [];
        for ($i = 0; $i < $samples; $i++) {
            $this->queries = 0;
            $start = hrtime(true);
            $run();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        sort($times);
        $middle = intdiv($samples, 2);

        return ['samples' => $samples, 'median_ms' => round($samples % 2 ? $times[$middle] : ($times[$middle - 1] + $times[$middle]) / 2, 1),
            'p95_ms' => round($times[(int) ceil($samples * 0.95) - 1], 1), 'queries' => $this->queries, 'peak_extra_mb' => round((memory_get_peak_usage() - $base) / 1048576, 1)];
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return array_combine(self::TABLES, array_map(fn (string $table) => DB::table($table)->count(), self::TABLES));
    }
}
