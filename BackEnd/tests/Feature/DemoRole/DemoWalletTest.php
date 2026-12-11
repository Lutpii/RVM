<?php

namespace Tests\Feature\DemoRole;

use App\Models\AppSetting;
use App\Models\DemoPointsHistory;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\DemoWallet;
use App\Services\DemoWalletException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class DemoWalletTest extends TestCase
{
    // Independent connections must see committed fixtures, not a test transaction.
    use DatabaseMigrations;
    use EmulatesTidbSnapshot;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
        $this->flag(true);
    }

    private function flag(bool $enabled, array $ids = []): void
    {
        AppSetting::updateOrCreate(['key' => 'demo_role'],
            ['value' => ['enabled' => $enabled, 'allow_user_ids' => $ids, 'ticks_enabled' => false]]);
    }

    private function user(string $role = 'demo', int $balance = 100): User
    {
        $user = new User(['name' => 'Wallet tester', 'email' => Str::uuid() . '@test.local',
            'role' => 'user', 'is_verified' => 1, 'password_hash' => bcrypt('password'), 'total_points' => 777]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => $balance])->save();
        return $user;
    }

    private function wallet(): DemoWallet { return app(DemoWallet::class); }

    private function onPeer($peer, callable $act): mixed
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection($peer->getName());
        try {
            return $act();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function refuses(string $code, callable $act): DemoWalletException
    {
        try {
            $act();
        } catch (DemoWalletException $e) {
            $this->assertSame($code, $e->errorCode);
            return $e;
        }
        $this->fail('Expected wallet refusal: ' . $code);
    }

    private function cashout(User $owner, string $status = 'pending', array $extra = []): RewardRedemption
    {
        $row = new RewardRedemption(['user_id' => $owner->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 50, 'ewallet_provider' => 'Simulated', 'ewallet_account' => 'test',
            'payout_method' => 'simulated', 'payout_status' => $status]);
        $row->forceFill(['is_demo' => true] + $extra)->save();
        return $row;
    }

    public function test_credit_is_idempotent_per_event_key(): void
    {
        $owner = $this->user();
        $first = $this->wallet()->credit($owner, 20, 'item:1', 'item', 1);
        $replay = $this->wallet()->credit($owner, 20, 'item:1', 'item', 1);
        $this->assertSame($first->id, $replay->id);
        $this->assertSame(120, $owner->fresh()->demo_total_points);
        $this->assertSame(20, $first->points_change);
        $this->assertSame(120, $first->balance_after);
        $this->assertSame('earned', $first->type);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_conflicting_event_key_reuse_is_refused(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $this->wallet()->credit($owner, 20, 'shared', 'item', 1);
        foreach ([[$other, 20, 'item', 1], [$owner, 21, 'item', 1],
            [$owner, 20, 'batch', 1], [$owner, 20, 'item', 2], [$owner, 20, 'item', null]] as $args) {
            [$who, $points, $kind, $id] = $args;
            $this->refuses('event_key_conflict', fn () => $this->wallet()->credit($who, $points, 'shared', $kind, $id));
        }
        $this->refuses('event_key_conflict', fn () => $this->wallet()->debit($owner, 20, 'shared', 'item', 1));
        $this->refuses('event_key_conflict', fn () => $this->wallet()->refund($owner, 20, 'shared', 'item', 1));
        $this->assertSame(120, $owner->fresh()->demo_total_points);
        $this->assertSame(100, $other->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_debit_refuses_overdraft(): void
    {
        $owner = $this->user();
        $this->refuses('insufficient_demo_points', fn () => $this->wallet()->debit($owner, 101, 'spend', 'cashout', 1));
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
        $row = $this->wallet()->debit($owner, 100, 'spend', 'cashout', 1);
        $this->assertSame(-100, $row->points_change);
        $this->assertSame('redeemed', $row->type);
        $this->assertSame(0, $row->balance_after);
        $this->assertSame($row->id, $this->wallet()->debit($owner, 100, 'spend', 'cashout', 1)->id);
    }

    public function test_credit_refused_for_non_demo_owner_or_flag_off(): void
    {
        $owner = $this->user();
        User::whereKey($owner->id)->update(['account_role' => 'user']);
        foreach (['credit', 'debit', 'adjust'] as $method) {
            $this->refuses('demo_owner_required', fn () => $method === 'adjust'
                ? $this->wallet()->adjust($owner, $this->user('admin'), 10, 'test')
                : $this->wallet()->$method($owner, 10, 'blocked', 'item', 1));
        }
        User::whereKey($owner->id)->update(['account_role' => 'demo']);
        $this->flag(false);
        foreach (['credit', 'debit'] as $method) {
            $this->refuses('demo_role_disabled', fn () => $this->wallet()->$method($owner, 10, 'blocked', 'item', 1));
        }
        $this->flag(true, [$owner->id + 100]);
        $this->refuses('demo_role_disabled', fn () => $this->wallet()->credit($owner, 10, 'blocked', 'item', 1));
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_reset_all_zeroes_and_writes_ledger(): void
    {
        $actor = $this->user('admin');
        $first = $this->user();
        $second = $this->user('demo', 25);
        $empty = $this->user('demo', 0);
        $real = $this->user('user');
        $this->flag(false);
        $this->assertSame(2, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
        foreach ([$first, $second, $empty] as $owner) $this->assertSame(0, $owner->fresh()->demo_total_points);
        $this->assertSame(100, $real->fresh()->demo_total_points);
        $this->assertSame(100, $actor->fresh()->demo_total_points);
        $this->assertDatabaseHas('demo_points_history', ['user_id' => $first->id, 'points_change' => -100,
            'balance_after' => 0, 'type' => 'reset', 'source_id' => $actor->id]);
        $this->assertDatabaseHas('demo_points_history', ['user_id' => $second->id, 'points_change' => -25, 'type' => 'reset']);
        $this->assertSame(0, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
        $this->assertDatabaseCount('demo_points_history', 2);
    }

    public function test_reset_all_refused_while_simulated_cash_outs_open(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        $this->cashout($owner);
        $this->cashout($owner, 'processing');
        $e = $this->refuses('simulated_cash_outs_open', fn () => $this->wallet()->resetAll($actor, (string) Str::uuid()));
        $this->assertSame(2, $e->payload['count']);
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
        RewardRedemption::query()->update(['payout_status' => 'rejected']);
        $this->assertSame(1, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
    }

    public function test_reset_uses_record_class_and_ignores_real_requests_and_vouchers(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        $this->cashout($owner)->forceFill(['is_demo' => false, 'payout_method' => 'manual'])->save();
        $this->cashout($owner)->forceFill(['ewallet_provider' => null])->save();
        $classified = $this->cashout($owner)->forceFill(['is_demo' => true, 'payout_method' => 'manual']);
        $classified->save();
        $this->refuses('simulated_cash_outs_open', fn () => $this->wallet()->resetAll($actor, (string) Str::uuid()));
        $classified->update(['payout_status' => 'paid']);
        $this->assertSame(1, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
    }

    public function test_reset_all_sees_requests_committed_before_its_lock(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        $this->afterStaleSnapshot(function ($peer) use ($owner) {
            $peer->table('reward_redemptions')->insert(['user_id' => $owner->id, 'reward_name' => 'Cash Redemption',
                'points_spent' => 20, 'ewallet_provider' => 'Simulated', 'payout_method' => 'simulated',
                'payout_status' => 'pending', 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }, function () use ($actor) {
            $e = $this->refuses('simulated_cash_outs_open', fn () => $this->wallet()->resetAll($actor, (string) Str::uuid()));
            $this->assertSame(1, $e->payload['count']);
        });
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_writers_wait_on_the_owner_lock(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        config(['database.connections.wallet_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('wallet_peer');
        $timeout = (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $peer->beginTransaction();
        try {
            $peer->table('users')->where('id', $owner->id)->lockForUpdate()->first();
            foreach (['credit', 'debit', 'refund', 'resetAll', 'adjust', 'zero'] as $method) {
                try {
                    match ($method) {
                        'resetAll' => $this->wallet()->resetAll($actor, (string) Str::uuid()),
                        'adjust' => $this->wallet()->adjust($owner, $actor, 20, 'test'),
                        'zero' => $this->wallet()->zero($owner, $actor, 'test'),
                        default => $this->wallet()->$method($owner, 10, $method, 'item', 1),
                    };
                    $this->fail($method . ' must wait on owner');
                } catch (QueryException $e) {
                    $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0), $method);
                }
                $this->assertDatabaseCount('demo_points_history', 0);
                $this->assertDatabaseCount('reward_redemptions', 0);
                $this->assertSame(100, $owner->fresh()->demo_total_points);
            }
        } finally {
            $peer->rollBack();
            DB::disconnect('wallet_peer');
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }
    }

    public function test_reset_all_serializes_with_concurrent_writers(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        // A peer reset wins after this transaction took a snapshot; a later debit must see zero.
        $this->afterStaleSnapshot(function ($peer) use ($actor) {
            $this->assertSame(1, $this->onPeer($peer, fn () => $this->wallet()->resetAll($actor, (string) Str::uuid()))['reset_accounts']);
        }, function () use ($owner) {
            $this->refuses('insufficient_demo_points', fn () => $this->wallet()->debit($owner, 10, 'later', 'cashout', 1));
        });
        $this->wallet()->refund($owner, 15, 'refund', 'cashout', 2);
        $this->assertSame(1, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
        $this->wallet()->credit($owner, 7, 'after-reset', 'item', 3);
        $this->assertSame(7, $owner->fresh()->demo_total_points);
        $this->assertSame([-100, 15, -15, 7], DemoPointsHistory::orderBy('id')->pluck('points_change')->all());
    }

    public function test_reset_all_uses_current_balance_after_concurrent_refund(): void
    {
        $owner = $this->user();
        // Also exercises the owner-before-actor id ordering, unlike the other reset fixtures.
        $actor = $this->user('admin');
        $this->afterStaleSnapshot(function ($peer) use ($owner) {
            $this->onPeer($peer, fn () => $this->wallet()->refund($owner, 20, 'peer-refund', 'cashout', 1));
        }, function () use ($actor) {
            $this->assertSame(1, $this->wallet()->resetAll($actor, (string) Str::uuid())['reset_accounts']);
            $this->assertDatabaseHas('demo_points_history', ['type' => 'reset', 'points_change' => -120, 'balance_after' => 0]);
        });
        // The outer snapshot transaction rolls back its reset, but the peer refund stays committed.
        $this->assertSame(120, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_nested_wallet_changes_roll_back_with_the_callers_transaction(): void
    {
        $owner = $this->user();
        try {
            DB::transaction(function () use ($owner) {
                $this->wallet()->debit($owner, 50, 'atomic', 'cashout', 1);
                $this->cashout($owner);
                throw new \RuntimeException('Source write failed');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Source write failed', $e->getMessage());
        }
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    public function test_refund_works_while_paused_and_only_once(): void
    {
        $owner = $this->user();
        User::whereKey($owner->id)->update(['account_role' => 'user']);
        $this->flag(false);
        AppSetting::whereKey('ops')->update(['value' => json_encode(['paused' => true])]);
        $first = $this->wallet()->refund($owner, 20, 'refund', 'cashout', 1);
        $this->assertSame($first->id, $this->wallet()->refund($owner, 20, 'refund', 'cashout', 1)->id);
        $this->assertSame('refund', $first->type);
        $this->assertSame(120, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_stale_admin_cannot_adjust_or_reset(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        foreach ([['account_role' => 'user'], ['account_role' => 'admin', 'account_status' => 'suspended']] as $change) {
            User::whereKey($actor->id)->update($change);
            foreach (['adjust', 'zero', 'resetAll'] as $method) {
                $this->refuses('admin_required', fn () => match ($method) {
                    'adjust' => $this->wallet()->adjust($owner, $actor, 20, 'test'),
                    'zero' => $this->wallet()->zero($owner, $actor, 'test'),
                    default => $this->wallet()->resetAll($actor, (string) Str::uuid()),
                });
            }
        }
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_adjust_and_zero_use_current_balance_and_keep_history(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        User::whereKey($owner->id)->update(['demo_total_points' => 35]);
        $row = $this->wallet()->adjust($owner, $actor, 50, 'Correct balance');
        $this->assertSame(15, $row->points_change);
        $this->assertSame('adjustment', $row->type);
        User::whereKey($owner->id)->update(['account_role' => 'user']);
        $zero = $this->wallet()->zero($owner, $actor, 'Role change');
        $this->assertSame(-50, $zero->points_change);
        $this->assertNull($this->wallet()->zero($owner, $actor, 'Role change'));
        $this->assertSame(0, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 2);
        $audit = DB::table('operational_audit_logs')->where('action', 'demo_points_adjusted')->first();
        $this->assertNotNull($audit);
        $details = json_decode($audit->details, true);
        $this->assertSame('Correct balance', $details['reason']);
        $this->assertSame(35, $details['before']);
        $this->assertSame(50, $details['after']);
        $this->assertSame($owner->id, $details['user_id']);
        $this->assertEquals($actor->id, $audit->actor_id);
    }

    public function test_real_total_points_never_change(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        $this->wallet()->credit($owner, 20, 'credit', 'item', 1);
        $this->wallet()->debit($owner, 10, 'debit', 'cashout', 2);
        $this->wallet()->refund($owner, 10, 'refund', 'cashout', 2);
        $this->wallet()->adjust($owner, $actor, 50, 'test');
        $this->wallet()->zero($owner, $actor, 'test');
        $this->wallet()->credit($owner, 30, 'again', 'item', 3);
        $this->wallet()->resetAll($actor, (string) Str::uuid());
        $this->assertEquals(777, $owner->fresh()->total_points);
        $this->assertEquals(777, $actor->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_invalid_amounts_are_refused_without_writes(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        foreach (['credit', 'debit', 'refund'] as $method) {
            foreach ([0, -1] as $points) {
                $this->refuses('invalid_points', fn () => $this->wallet()->$method($owner, $points, 'invalid', 'item', 1));
            }
        }
        $this->refuses('invalid_points', fn () => $this->wallet()->adjust($owner, $actor, -1, 'test'));
        $this->refuses('invalid_points', fn () => $this->wallet()->credit($owner, PHP_INT_MAX, 'overflow', 'item', 1));
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_ops_pause_refuses_admissions_without_writes(): void
    {
        $actor = $this->user('admin');
        $owner = $this->user();
        AppSetting::whereKey('ops')->update(['value' => json_encode(['paused' => true])]);
        foreach (['credit', 'debit', 'adjust', 'zero', 'resetAll'] as $method) {
            try {
                match ($method) {
                    'resetAll' => $this->wallet()->resetAll($actor, (string) Str::uuid()),
                    'adjust' => $this->wallet()->adjust($owner, $actor, 10, 'test'),
                    'zero' => $this->wallet()->zero($owner, $actor, 'test'),
                    default => $this->wallet()->$method($owner, 10, $method, 'item', 1),
                };
                $this->fail($method . ' must honor ops pause');
            } catch (\App\Exceptions\PausedForMaintenance $e) {
                $this->assertSame(503, $e->render()->getStatusCode());
                $this->assertSame('paused_for_maintenance', $e->render()->getData(true)['code']);
            }
        }
        $this->assertSame(100, $owner->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 0);
    }
}
