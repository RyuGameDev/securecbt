<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        if (! $app->environment('testing') || config('database.default') !== 'mysql'
            || ! str_ends_with((string) config('database.connections.mysql.database'), '_test')
            || config('database.connections.mysql.url')) {
            throw new RuntimeException('Pengujian wajib memakai basis data MySQL khusus dengan akhiran _test.');
        }

        return $app;
    }
}
