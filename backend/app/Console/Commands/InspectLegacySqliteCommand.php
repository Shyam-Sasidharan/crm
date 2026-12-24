<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;

class InspectLegacySqliteCommand extends Command
{
    protected $signature = 'crm:inspect-legacy-sqlite';
    protected $description = 'Read-only inventory of the preserved legacy SQLite database (counts only).';

    public function handle(): int
    {
        $path = database_path('database.sqlite');
        if (! is_file($path)) {
            $this->info('No legacy SQLite database found.');
            return self::SUCCESS;
        }
        $db = new PDO('sqlite:file:'.str_replace('\\', '/', $path).'?mode=ro');
        $db->exec('PRAGMA query_only = ON');
        $rows = [];
        foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $quoted = '"'.str_replace('"', '""', $table).'"';
            $rows[] = [$table, $db->query('SELECT COUNT(*) FROM '.$quoted)->fetchColumn()];
        }
        $this->table(['Legacy table', 'Records'], $rows);
        return self::SUCCESS;
    }
}
