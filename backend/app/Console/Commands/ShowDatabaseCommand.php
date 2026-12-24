<?php

namespace App\Console\Commands;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Console\ShowCommand;
use Illuminate\Database\Schema\Builder;

class ShowDatabaseCommand extends ShowCommand
{
    protected function tables(ConnectionInterface $connection, Builder $schema)
    {
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return parent::tables($connection, $schema);
        }
        return collect($schema->getTables($connection->getDatabaseName()))->map(fn ($table) => [
            ...$table,
            'table' => $table['name'],
            'rows' => $this->option('counts')
                ? $connection->withoutTablePrefix(fn ($db) => $db->table($table['name'])->count())
                : null,
        ]);
    }

    protected function views(ConnectionInterface $connection, Builder $schema)
    {
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return parent::views($connection, $schema);
        }
        return collect($schema->getViews($connection->getDatabaseName()))->map(fn ($view) => [
            ...$view,
            'view' => $view['name'],
            'rows' => $connection->withoutTablePrefix(fn ($db) => $db->table($view['name'])->count()),
        ]);
    }
}
