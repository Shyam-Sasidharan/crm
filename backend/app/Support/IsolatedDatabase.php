<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** One rule for every tool that writes test data: it asks the live connection, because configuration can be stale. */
final class IsolatedDatabase
{
    public const BROWSER = 'crm_e2e_testing';

    public static function name(): string
    {
        return (string) DB::selectOne('SELECT DATABASE() AS db')->db;
    }

    public static function isBrowserDatabase(): bool
    {
        return app()->environment('testing') && DB::connection()->getDriverName() === 'mysql' && self::name() === self::BROWSER;
    }
}
