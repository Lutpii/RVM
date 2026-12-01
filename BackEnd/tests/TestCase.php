<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function assertSafeTestDatabase(?string $connection = null): void
    {
        // Read configuration only: reject before opening a connection or running DDL.
        $explicit = (string) getenv('DB_DATABASE');
        $connection ??= $this->app['config']->get('database.default');
        $configuration = (new \Illuminate\Database\ConfigurationUrlParser)->parseConfiguration(
            $this->app['config']->get("database.connections.{$connection}", [])
        );
        $database = (string) ($configuration['database'] ?? '');
        foreach ([$explicit, $database] as $name) {
            $this->assertStringStartsWith('rvm_db_test_', $name, 'An explicit suffixed test database is required.');
            $this->assertNotSame('rvm_db_test_', $name, 'The test database suffix must not be empty.');
        }
    }

    protected function setUpTraits()
    {
        $this->assertSafeTestDatabase();
        return parent::setUpTraits();
    }

    public function artisan($command, $parameters = [])
    {
        if ($command === 'migrate' || str_starts_with($command, 'migrate:') || $command === 'db:wipe') {
            $this->assertSafeTestDatabase($parameters['--database'] ?? null);
        }
        return parent::artisan($command, $parameters);
    }
}
