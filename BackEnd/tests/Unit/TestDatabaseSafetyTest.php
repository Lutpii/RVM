<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

class TestDatabaseSafetyTest extends TestCase
{
    public function test_unsafe_database_is_rejected_before_refresh_or_migrations(): void
    {
        foreach (['rvm_db', 'rvm_db_test', 'rvm_db_test_'] as $database) {
            foreach ([new class('probe') extends DatabaseSafetyProbe {
                use RefreshDatabase;
                public function refreshDatabase() { $this->databaseTouched = true; }
            }, new class('probe') extends DatabaseSafetyProbe {
                use DatabaseMigrations;
                public function runDatabaseMigrations() { $this->databaseTouched = true; }
            }] as $probe) {
                $probe->configure($database);
                $rejected = false;
                try {
                    $probe->bootTraits();
                } catch (AssertionFailedError $e) {
                    $rejected = true;
                }
                $this->assertTrue($rejected, "Unsafe database {$database} was accepted");
                $this->assertFalse($probe->databaseTouched, 'Guard must run before destructive traits');
            }
        }
    }

    public function test_migration_commands_recheck_database_before_invoking_kernel(): void
    {
        foreach (['migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'] as $command) {
            $probe = new class('probe') extends DatabaseSafetyProbe {};
            $probe->configure('rvm_db_test');
            $rejected = false;
            try {
                $probe->artisan($command);
            } catch (AssertionFailedError $e) {
                $rejected = true;
            }
            $this->assertTrue($rejected, "{$command} accepted an unsafe database");
            $this->assertFalse($probe->databaseTouched);
        }
    }

    public function test_phpunit_requires_an_explicit_database_without_a_default(): void
    {
        $xml = simplexml_load_file(__DIR__.'/../../phpunit.xml');
        $this->assertCount(0, $xml->xpath('//env[@name="DB_DATABASE"]'));
    }

    public function test_suffixed_database_is_allowed_without_opening_a_connection(): void
    {
        $probe = new class('probe') extends DatabaseSafetyProbe {
            use RefreshDatabase;
            public function refreshDatabase() { $this->databaseTouched = true; }
        };
        $probe->configure('rvm_db_test_demo_codex');
        $probe->bootTraits();
        $this->assertTrue($probe->databaseTouched);
    }

    public function test_missing_explicit_database_is_rejected_even_with_safe_config(): void
    {
        $explicit = getenv('DB_DATABASE');
        $probe = new class('probe') extends DatabaseSafetyProbe {};
        $probe->configure('rvm_db_test_demo_codex');
        putenv('DB_DATABASE');
        try {
            $this->expectException(AssertionFailedError::class);
            $probe->bootTraits();
        } finally {
            putenv($explicit === false ? 'DB_DATABASE' : 'DB_DATABASE='.$explicit);
        }
    }

    public function test_named_migration_connection_is_guarded(): void
    {
        $probe = new class('probe') extends DatabaseSafetyProbe {};
        $probe->configure('rvm_db_test_demo_codex', 'rvm_db_test');
        try {
            $probe->artisan('migrate:fresh', ['--database' => 'alternate']);
            $this->fail('Unsafe alternate database was accepted');
        } catch (AssertionFailedError $e) {
            $this->assertFalse($probe->databaseTouched);
            $this->assertStringContainsString('explicit suffixed test database', $e->getMessage());
        }
    }

    public function test_database_url_cannot_override_the_guard_with_an_unsafe_database(): void
    {
        $probe = new class('probe') extends DatabaseSafetyProbe {};
        $probe->configure('rvm_db_test_demo_codex', null, 'mysql://127.0.0.1/rvm_db_test');
        $this->expectException(AssertionFailedError::class);
        $probe->bootTraits();
    }
}

abstract class DatabaseSafetyProbe extends \Tests\TestCase
{
    public bool $databaseTouched = false;

    public function configure(string $database, ?string $alternate = null, ?string $url = null): void
    {
        // No DB manager or connection exists: unsafe names are configuration-only fixtures.
        $this->app = new Application;
        $this->app->instance('config', new Repository(['database' => ['default' => 'mysql',
            'connections' => ['mysql' => ['database' => $database, 'url' => $url], 'alternate' => ['database' => $alternate]]]]));
        $this->mockConsoleOutput = false;
        $this->app->instance(Kernel::class, new class($this) {
            public function __construct(private DatabaseSafetyProbe $probe) {}
            public function call($command, $parameters): int
            {
                $this->probe->databaseTouched = true;
                return 0;
            }
        });
    }

    public function bootTraits(): void { $this->setUpTraits(); }
}
