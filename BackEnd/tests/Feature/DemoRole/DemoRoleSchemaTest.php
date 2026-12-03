<?php

namespace Tests\Feature\DemoRole;

use App\Models\DemoDataAnnotation;
use App\Models\DemoGenerationRun;
use App\Models\DemoPointsHistory;
use App\Models\DemoSourceKey;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutAccount;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoRoleSchemaTest extends TestCase
{
    public function test_demo_columns_exist_with_safe_defaults(): void
    {
        // This test runs DDL, so it intentionally does not use RefreshDatabase's transaction.
        // Refuse to migrate anything except the dedicated local Codex test database.
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        // This test rebuilds the schema: only a dedicated rvm_db_test_* database, never rvm_db or rvm_db_test.
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());

        // DDL commits implicitly on MySQL. Leave a clean migrated database even on failure,
        // and make the next RefreshDatabase test rebuild instead of reusing legacy fixtures.
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
            RefreshDatabaseState::$migrated = false;
        });

        $legacyPaths = array_map(fn ($path) => 'database/migrations/' . basename($path),
            array_filter(glob(database_path('migrations/*.php')),
                fn ($path) => basename($path) < '2026_12_02_000000'));
        $this->artisan('migrate:fresh', ['--path' => array_values($legacyPaths), '--force' => true])->assertExitCode(0);

        $userId = DB::table('users')->insertGetId([
            'name' => 'Legacy', 'email' => 'legacy-schema@test.local', 'role' => 'user', 'total_points' => 137,
        ]);
        $machineId = DB::table('rvm_machines')->insertGetId([
            'machine_code' => 'SCHEMA-LEGACY', 'name' => 'Legacy machine', 'location_name' => 'Lobby', 'is_demo' => false,
        ]);
        $sessionId = DB::table('recycling_sessions')->insertGetId([
            'session_code' => 'SCHEMA-LEGACY', 'user_id' => $userId, 'machine_id' => $machineId,
            'start_points' => 130, 'end_points' => 137, 'points_earned' => 7, 'is_demo' => false,
        ]);
        $transactionId = DB::table('transactions')->insertGetId([
            'session_id' => $sessionId, 'user_id' => $userId, 'machine_id' => $machineId,
            'material_selected' => 'plastic', 'points_earned' => 7, 'is_demo' => false,
        ]);
        $historyId = DB::table('points_history')->insertGetId([
            'user_id' => $userId, 'transaction_id' => $transactionId, 'session_id' => $sessionId,
            'points_change' => 7, 'balance_after' => 137, 'type' => 'earned',
        ]);
        $redemptionId = DB::table('reward_redemptions')->insertGetId([
            'user_id' => $userId, 'reward_name' => 'Legacy voucher', 'points_spent' => 12,
        ]);
        $accountId = DB::table('user_payout_accounts')->insertGetId([
            'user_id' => $userId, 'destination_type' => 'ewallet', 'provider' => 'tng', 'account' => '0123456789',
        ]);
        $notificationId = DB::table('cash_out_notifications')->insertGetId([
            'redemption_id' => $redemptionId, 'channel' => 'email', 'step' => 'mail', 'event' => 'created',
        ]);
        $legacyIds = [
            'users' => $userId, 'rvm_machines' => $machineId, 'recycling_sessions' => $sessionId,
            'transactions' => $transactionId, 'points_history' => $historyId,
            'reward_redemptions' => $redemptionId, 'user_payout_accounts' => $accountId,
            'cash_out_notifications' => $notificationId,
        ];
        $before = [];
        foreach ($legacyIds as $table => $id) {
            $before[$table] = (array) DB::table($table)->find($id);
        }

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $columns = [
            'users' => ['account_role', 'demo_total_points', 'must_change_password'],
            'recycling_sessions' => ['credit_currency', 'demo_start_points', 'demo_end_points', 'demo_points_earned'],
            'transactions' => ['demo_points_earned'],
            'reward_redemptions' => ['is_demo', 'demo_refund_history_id'],
            'user_payout_accounts' => ['is_demo'],
            'rvm_machines' => ['activity_count'],
            'cash_out_notifications' => ['suppressed_at'],
            'demo_points_history' => ['id', 'user_id', 'points_change', 'balance_after', 'type', 'source_kind', 'source_id', 'event_key', 'created_at', 'updated_at'],
            'demo_data_annotations' => ['id', 'entity_type', 'entity_id', 'revision', 'classification', 'reason', 'actor_id', 'created_at'],
            'demo_generation_runs' => ['id', 'run_key', 'kind', 'seed', 'window_start', 'window_end', 'created_at'],
            'demo_source_keys' => ['id', 'source_key', 'run_id', 'entity_type', 'entity_id', 'created_at'],
            'operational_audit_logs' => ['id', 'principal', 'actor_id', 'action', 'details', 'created_at'],
        ];
        foreach ($columns as $table => $names) {
            $this->assertTrue(Schema::hasColumns($table, $names), "Missing demo schema on {$table}");
        }
        foreach ($legacyIds as $table => $id) {
            $after = (array) DB::table($table)->find($id);
            $expected = $before[$table];
            if ($table === 'rvm_machines') { // later migration widens bin levels to DECIMAL(5,2): same value, new representation
                foreach (['aluminum_level', 'plastic_level', 'glass_level', 'paper_level'] as $level) {
                    $expected[$level] = (float) $expected[$level];
                    $after[$level] = (float) $after[$level];
                }
            }
            $this->assertSame($expected, array_intersect_key($after, $expected), "Legacy {$table} changed");
        }

        $user = User::findOrFail($userId);
        $this->assertNull($user->account_role);
        $this->assertSame(0, $user->demo_total_points);
        $this->assertFalse($user->must_change_password);
        $session = RecyclingSession::findOrFail($sessionId);
        $this->assertNull($session->credit_currency);
        foreach (['demo_start_points', 'demo_end_points', 'demo_points_earned'] as $field) {
            $this->assertSame(0, $session->$field);
        }
        $this->assertSame(0, Transaction::findOrFail($transactionId)->demo_points_earned);
        $this->assertNull(RewardRedemption::findOrFail($redemptionId)->is_demo);
        $this->assertNull(RewardRedemption::findOrFail($redemptionId)->demo_refund_history_id);
        $this->assertNull(UserPayoutAccount::findOrFail($accountId)->is_demo);
        $this->assertEquals(0, DB::table('rvm_machines')->find($machineId)->activity_count);
        $this->assertNull(DB::table('cash_out_notifications')->find($notificationId)->suppressed_at);

        // Server-owned fields must survive round trips without becoming mass assignable.
        $newFields = [
            User::class => ['account_role', 'demo_total_points', 'must_change_password'],
            RecyclingSession::class => ['credit_currency', 'demo_start_points', 'demo_end_points', 'demo_points_earned'],
            Transaction::class => ['demo_points_earned'],
            RewardRedemption::class => ['is_demo', 'demo_refund_history_id'],
            UserPayoutAccount::class => ['is_demo'],
        ];
        foreach ($newFields as $class => $fields) {
            foreach ($fields as $field) {
                $this->assertFalse((new $class)->isFillable($field), "{$class}.{$field} must be server-owned");
            }
        }
        $user->forceFill(['account_role' => 'demo', 'demo_total_points' => '4294967296', 'must_change_password' => 1])->save();
        $this->assertSame('demo', $user->fresh()->account_role);
        $this->assertSame(4294967296, $user->fresh()->demo_total_points);
        $this->assertTrue($user->fresh()->must_change_password);
        $session->forceFill(['credit_currency' => 'demo', 'demo_start_points' => '5', 'demo_end_points' => '12', 'demo_points_earned' => '7'])->save();
        $this->assertSame('demo', $session->fresh()->credit_currency);
        $this->assertSame(5, $session->fresh()->demo_start_points);
        $this->assertSame(12, $session->fresh()->demo_end_points);
        $this->assertSame(7, $session->fresh()->demo_points_earned);
        $transaction = Transaction::findOrFail($transactionId);
        $transaction->forceFill(['demo_points_earned' => '7'])->save();
        $this->assertSame(7, $transaction->fresh()->demo_points_earned);
        $redemption = RewardRedemption::findOrFail($redemptionId);
        $account = UserPayoutAccount::findOrFail($accountId);
        foreach ([$redemption, $account] as $model) {
            $model->forceFill(['is_demo' => 1])->save();
            $this->assertTrue($model->fresh()->is_demo);
            $model->forceFill(['is_demo' => 0])->save();
            $this->assertFalse($model->fresh()->is_demo);
        }

        $history = (new DemoPointsHistory)->forceFill([
            'user_id' => $userId, 'points_change' => '-7', 'balance_after' => '4294967289',
            'type' => 'redeemed', 'source_kind' => 'redemption', 'source_id' => null, 'event_key' => 'schema:debit:1',
        ]);
        $history->save();
        $this->assertSame(-7, $history->fresh()->points_change);
        $this->assertSame(4294967289, $history->fresh()->balance_after);
        $this->assertSame($userId, $history->fresh()->user_id);
        $this->assertNull($history->fresh()->source_id);
        $this->assertDuplicateRejected('demo_points_history', $history->getAttributes());
        $redemption->forceFill(['demo_refund_history_id' => (string) $history->id])->save();
        $this->assertSame($history->id, $redemption->fresh()->demo_refund_history_id);

        $run = (new DemoGenerationRun)->forceFill([
            'run_key' => 'schema-run', 'kind' => 'cli', 'seed' => 42,
            'window_start' => '2026-12-01 00:00:00', 'window_end' => '2026-12-01 01:00:00',
        ]);
        $run->save();
        $this->assertSame(42, $run->fresh()->seed);
        $this->assertSame('2026-12-01 00:00:00', $run->fresh()->window_start->format('Y-m-d H:i:s'));
        $this->assertNotNull($run->fresh()->created_at);
        $this->assertDuplicateRejected('demo_generation_runs', $run->getAttributes());
        $source = (new DemoSourceKey)->forceFill([
            'source_key' => 'platform-batch:SCHEMA:2026-12-01T00:00',
            'run_id' => $run->id, 'entity_type' => 'platform_batch', 'entity_id' => $transactionId,
        ]);
        $source->save();
        $this->assertSame($run->id, $source->fresh()->run_id);
        $this->assertSame($transactionId, $source->fresh()->entity_id);
        $source->forceFill(['entity_id' => null])->save();
        $this->assertNull($source->fresh()->entity_id);
        $this->assertNotNull($source->fresh()->created_at);
        $this->assertDuplicateRejected('demo_source_keys', $source->getAttributes());
        $annotation = (new DemoDataAnnotation)->forceFill([
            'entity_type' => 'redemption', 'entity_id' => $redemptionId, 'revision' => 1,
            'classification' => 'quarantine', 'reason' => 'Legacy origin requires review', 'actor_id' => null,
        ]);
        $annotation->save();
        $this->assertSame(1, $annotation->fresh()->revision);
        $this->assertSame($redemptionId, $annotation->fresh()->entity_id);
        $this->assertNull($annotation->fresh()->actor_id);
        $this->assertNotNull($annotation->fresh()->created_at);
        $this->assertDuplicateRejected('demo_data_annotations', $annotation->getAttributes());
        $revision = $annotation->replicate()->forceFill(['revision' => 2, 'classification' => 'real']);
        $revision->save();
        $this->assertSame(2, DemoDataAnnotation::where('entity_id', $redemptionId)->count());
        DB::table('operational_audit_logs')->insert([
            'principal' => 'system:cli:schema-test', 'actor_id' => null, 'action' => 'schema_test',
            'details' => json_encode(['run_id' => $run->id]), 'created_at' => now(),
        ]);
        $this->assertDatabaseHas('operational_audit_logs', ['principal' => 'system:cli:schema-test', 'actor_id' => null]);

        $this->assertIndex('demo_points_history', ['user_id', 'created_at', 'id']);
        $this->assertIndex('reward_redemptions', ['is_demo', 'payout_status']);
        $this->assertIndex('recycling_sessions', ['is_demo', 'started_at']);
        $this->assertIndex('users', ['account_role']);
        $status = DB::selectOne("SHOW COLUMNS FROM cash_out_notifications WHERE Field = 'status'");
        $this->assertSame("enum('pending','sent','failed')", $status->Type);
    }

    private function assertDuplicateRejected(string $table, array $attributes): void
    {
        unset($attributes['id']);
        try {
            DB::table($table)->insert($attributes);
            $this->fail("{$table} accepted a duplicate identity");
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1062, $exception->errorInfo[1]);
        }
    }

    private function assertIndex(string $table, array $columns): void
    {
        $indexes = [];
        foreach (DB::select("SHOW INDEX FROM `{$table}`") as $index) {
            $indexes[$index->Key_name][$index->Seq_in_index] = $index->Column_name;
        }
        foreach ($indexes as $index) {
            ksort($index);
            if (array_values($index) === $columns) {
                $this->addToAssertionCount(1);
                return;
            }
        }
        $this->fail("Missing {$table} index on " . implode(', ', $columns));
    }
}
