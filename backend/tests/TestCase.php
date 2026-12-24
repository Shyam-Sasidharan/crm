<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");
        if ($connection !== 'mysql' || $database !== 'crm_testing') {
            throw new \RuntimeException('Tests require the isolated MySQL database crm_testing.');
        }
        return $app;
    }
}
