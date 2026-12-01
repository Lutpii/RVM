<?php

namespace Tests\Feature\DemoRole;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MigrationIdempotencyTest extends TestCase
{
    public static function demoMigrations(): array
    {
        $cases = [];
        foreach (glob(__DIR__.'/../../../database/migrations/2026_12_02_*.php') as $path) {
            $cases[basename($path, '.php')] = [basename($path)];
        }

        return $cases;
    }

    /** @dataProvider demoMigrations */
    public function test_completed_ddl_without_ledger_row_can_be_migrated_again(string $file): void
    {
        // No transaction trait: MySQL DDL commits implicitly. The base TestCase guard
        // runs before setup, and every migration command uses its guarded override.
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertStringStartsWith('rvm_db_test_', config('database.connections.mysql.database'));
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->first();
        $this->assertNotNull($original);
        $before = $this->schemaMetadata();

        try {
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->delete());
            $this->artisan('migrate', [
                '--path' => 'database/migrations/'.$file,
                '--force' => true,
            ])->assertExitCode(0);

            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $this->assertEquals($before, $this->schemaMetadata(), 'Retry must preserve columns and indexes.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->fail('Interrupted migration recovery failed: '.$e->getMessage());
        } finally {
            // Restore the original batch/id even on RED so subsequent cases and
            // rollback-oriented tests do not inherit a deliberately missing row.
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function schemaMetadata(): array
    {
        // Exclude statistics such as index cardinality that can change independently
        // of DDL; retain column types/defaults/order and index names/column order.
        return [
            DB::select('SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE,
                IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_SET_NAME, COLLATION_NAME
                FROM information_schema.columns WHERE table_schema = DATABASE()
                ORDER BY TABLE_NAME, ORDINAL_POSITION'),
            DB::select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX,
                COLUMN_NAME, COLLATION, SUB_PART, INDEX_TYPE
                FROM information_schema.statistics WHERE table_schema = DATABASE()
                ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'),
        ];
    }
}
