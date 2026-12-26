<?php

namespace Tests\Feature;

use App\Support\IsolatedDatabase;
use Tests\TestCase;

class IsolatedDatabaseTest extends TestCase
{
    public function test_the_probe_reports_the_live_database_and_disappears_outside_testing(): void
    {
        $this->getJson('/api/v1/testing/database')->assertOk()->assertExactJson(['environment' => 'testing', 'driver' => 'mysql', 'database' => IsolatedDatabase::name()]);

        $this->app['env'] = 'production';
        $this->getJson('/api/v1/testing/database')->assertNotFound();
    }

    public function test_browser_fixtures_are_refused_on_any_other_database(): void
    {
        $this->assertNotSame(IsolatedDatabase::BROWSER, IsolatedDatabase::name());
        $this->artisan('crm:prepare-e2e')->assertFailed();
        $this->artisan('crm:benchmark-leads')->assertFailed();
    }
}
