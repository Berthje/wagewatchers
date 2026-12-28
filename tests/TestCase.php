<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = config('database.default');
        $database = config("database.connections.$connection.database");

        if (! $app->environment('testing') || $connection !== 'pgsql' || config("database.connections.$connection.url") ||
            ! preg_match('/^ww_(test|entries|access|stats|legacy)(?:_test_\d+)?$/', (string) $database)) {
            throw new LogicException('Refusing to refresh anything except an isolated WageWatchers test database.');
        }

        return $app;
    }
}
