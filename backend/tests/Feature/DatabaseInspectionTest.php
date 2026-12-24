<?php

namespace Tests\Feature;

use App\Support\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseInspectionTest extends TestCase
{
    public function test_mysql_connection_can_read_server_connection_count(): void
    {
        $connection = DB::connection();
        $this->assertInstanceOf(MySqlConnection::class, $connection);
        $this->assertGreaterThanOrEqual(1, (int) $connection->threadCount());
    }

    public function test_database_inspection_command_reads_the_isolated_database(): void
    {
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('db:show', ['--database' => 'mysql', '--counts' => true]));
        $output = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('crm_testing', $output);
        $this->assertStringContainsString('Open Connections', $output);
        $this->assertStringContainsString('organizations', $output);
    }

    public function test_json_inspection_is_scoped_to_the_selected_database(): void
    {
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('db:show', ['--json' => true, '--counts' => true, '--views' => true]));
        $data = json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($data['tables']);
        foreach ($data['tables'] as $table) {
            $this->assertSame('crm_testing', $table['schema']);
        }
    }
}
