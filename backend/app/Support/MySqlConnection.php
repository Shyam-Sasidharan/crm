<?php

namespace App\Support;

use Illuminate\Database\MySqlConnection as LaravelMySqlConnection;
use Illuminate\Database\Query\Grammars\MariaDbGrammar;

class MySqlConnection extends LaravelMySqlConnection
{
    public function threadCount()
    {
        // XAMPP MariaDB does not provide MySQL's performance_schema.session_status.
        // Keep DB_CONNECTION=mysql while using Laravel's MariaDB status query.
        if ($this->isMaria()) {
            return $this->scalar((new MariaDbGrammar($this))->compileThreadCount());
        }

        return parent::threadCount();
    }
}
