<?php

namespace Tests\Feature;

use App\Models\{AdminLog, AppSetting, DemoPointsHistory, User};
use App\Services\DemoWallet;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class PointAdjustmentTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
    }

    private function user(string $role = 'user', int|string $balance = 100): User
    {
        $user = new User(['name' => 'Member', 'email' => Str::uuid().'@test.local',
            'password_hash' => bcrypt('password'), 'role' => $role === 'admin' ? 'admin' : 'user',
            'is_verified' => 1, 'total_points' => $role === 'demo' ? 777 : $balance]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => $role === 'demo' ? $balance : 0])->save();
        return $user;
    }

    private function payload(string $currency, array $extra = []): array
    {
        return $extra + ['request_key' => (string) Str::uuid(), 'currency' => $currency,
            'direction' => 'add', 'amount' => 50];
    }

    private function adjust(User $actor, User $owner, array $payload)
    {
        Sanctum::actingAs($actor);
        return $this->postJson('/api/admin/users/'.$owner->id.'/points/adjust', $payload);
    }

    public function test_adjust_matrix(): void
    {
        $actor = $this->user('admin');
        foreach (['real', 'demo'] as $currency) {
            $owner = $this->user($currency === 'real' ? 'user' : 'demo');
            $field = $currency === 'real' ? 'total_points' : 'demo_total_points';
            $table = $currency === 'real' ? 'points_history' : 'demo_points_history';
            $first = $this->adjust($actor, $owner, $this->payload($currency))->assertOk()
                ->assertJsonPath($field, 150)->json();
            $this->assertSame('add', $first['notice']['direction']);
            $this->assertSame(50, $first['notice']['points']);
            $this->adjust($actor, $owner, $this->payload($currency, ['direction' => 'remove', 'amount' => '30',
                'reason_code' => 'other', 'reason_text' => '  Duplicate credit  ', 'internal_note' => 'Private review']))
                ->assertOk()->assertJsonPath($field, 120)->assertJsonMissing(['internal_note' => 'Private review']);
            $this->assertSame(120, (int) $owner->fresh()->$field);
            $this->assertDatabaseHas($table, ['user_id' => $owner->id, 'points_change' => -30, 'balance_after' => 120]);
            $this->assertDatabaseHas('point_notices', ['user_id' => $owner->id, 'currency' => $currency,
                'ledger_table' => $table, 'direction' => 'remove', 'points' => 30, 'balance_after' => 120,
                'reason_text' => 'Duplicate credit']);
            $this->assertDatabaseHas('point_adjustment_operations', ['user_id' => $owner->id, 'amount' => 30,
                'internal_note' => 'Private review', 'reason_text' => 'Duplicate credit']);
        }
        $this->assertDatabaseCount('point_adjustment_operations', 4);
        $this->assertDatabaseCount('point_notices', 4);
        $this->assertSame(4, DB::table('operational_audit_logs')->where('action', 'points_adjusted')->count());
        $this->assertDatabaseCount('admin_logs', 4);
    }

    public function test_adjust_replay_after_client_reload(): void
    {
        $actor = $this->user('admin');
        foreach (['real', 'demo'] as $currency) {
            $owner = $this->user($currency === 'real' ? 'user' : 'demo');
            $payload = $this->payload($currency, ['reason_code' => 'other', 'reason_text' => '  Bonus  ']);
            $first = $this->adjust($actor, $owner, $payload)->assertOk()->json();
            // A later spend and role change cannot turn a lost reply into another adjustment.
            User::whereKey($owner->id)->update(['total_points' => 7, 'demo_total_points' => 9, 'account_role' => 'user']);
            $payload['amount'] = '50'; $payload['reason_text'] = 'Bonus';
            $this->assertSame($first, $this->adjust($actor->fresh(), $owner->fresh(), $payload)->assertOk()->json());
            $this->assertSame(7, (int) $owner->fresh()->total_points);
            $this->assertSame(9, $owner->fresh()->demo_total_points);
            foreach (['amount' => 51, 'currency' => $currency === 'real' ? 'demo' : 'real',
                'internal_note' => 'Different', 'direction' => 'remove'] as $key => $value) {
                $this->adjust($actor, $owner, [$key => $value] + $payload)->assertConflict();
            }
        }
        $this->assertDatabaseCount('point_notices', 2);
        $this->assertDatabaseCount('point_adjustment_operations', 2);
        $this->assertDatabaseCount('admin_logs', 2);
        $this->assertSame(2, DB::table('operational_audit_logs')->where('action', 'points_adjusted')->count());
    }

    public function test_invalid_adjustments_write_nothing(): void
    {
        $actor = $this->user('admin'); $owner = $this->user();
        foreach ([['direction' => 'remove', 'reason_code' => null], ['reason_code' => 'other'],
            ['reason_code' => 'invented'], ['reason_text' => 'Unclassified'], ['internal_note' => str_repeat('x', 1001)],
            ['reason_code' => 'other', 'reason_text' => str_repeat('x', 161)], ['amount' => 0], ['amount' => -1],
            ['amount' => '01'], ['amount' => '1e2'], ['amount' => 1.5], ['amount' => true], ['request_key' => 'bad'],
            ['currency' => 'demo'], ['direction' => 'remove', 'amount' => 101, 'reason_code' => 'misuse'],
            ['amount' => 2147483647]] as $extra) {
            $this->adjust($actor, $owner, $this->payload('real', $extra))->assertUnprocessable();
        }
        $this->assertDatabaseCount('point_notices', 0);
        $this->assertDatabaseCount('point_adjustment_operations', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('operational_audit_logs', 0);
        $this->assertSame(100, (int) $owner->fresh()->total_points);
    }

    public function test_pause_demotion_and_stale_authorization(): void
    {
        $actor = $this->user('admin'); $owner = $this->user(); $payload = $this->payload('real');
        $this->adjust($actor, $owner, $payload)->assertOk();
        AppSetting::whereKey('ops')->update(['value' => json_encode(['paused' => true])]);
        $this->adjust($actor, $owner, $payload)->assertStatus(503);
        AppSetting::whereKey('ops')->update(['value' => json_encode(['paused' => false])]);
        $this->afterStaleSnapshot(function ($peer) use ($actor) {
            $peer->table('users')->where('id', $actor->id)->update(['account_role' => 'user']);
        }, function () use ($actor, $owner, $payload) {
            $this->adjust($actor, $owner, $payload)->assertForbidden();
        });
        $this->assertDatabaseCount('point_notices', 1);
        $this->assertSame(150, (int) $owner->fresh()->total_points);
    }

    public function test_integer_boundaries(): void
    {
        $actor = $this->user('admin');
        foreach (['9007199254740990', '9007199254740991', '9007199254740992', '9007199254740993'] as $amount) {
            foreach ([$amount, (int) $amount] as $wire) {
                $owner = $this->user('demo', 0);
                $response = $this->adjust($actor, $owner, $this->payload('demo', ['amount' => $wire]));
                if (strcmp($amount, '9007199254740991') <= 0) $response->assertOk()->assertJsonPath('demo_total_points', (int) $amount);
                else $response->assertUnprocessable();
            }
        }
        foreach (['9007199254740992', '9223372036854775808', '18446744073709551615'] as $historical) {
            $owner = $this->user('demo', $historical);
            Sanctum::actingAs($owner);
            $this->getJson('/api/user/profile')->assertOk()->assertJsonPath('user.demo_total_points', $historical);
            $this->assertSame($historical, $owner->fresh()->toArray()['demo_total_points']);
            $formatter = new \ReflectionMethod(\App\Http\Controllers\AuthController::class, 'formatUser');
            $formatter->setAccessible(true);
            $this->assertSame($historical, $formatter->invoke(app(\App\Http\Controllers\AuthController::class), $owner->fresh())['demo_total_points']);
            $this->adjust($actor, $owner, $this->payload('demo', ['direction' => 'remove', 'amount' => 1, 'reason_code' => 'misuse']))->assertUnprocessable();
        }
        $owner = $this->user('demo', 9007199254740991);
        $this->adjust($actor, $owner, $this->payload('demo', ['amount' => 1]))->assertUnprocessable();
        $real = $this->user('user', 2147483646);
        $this->adjust($actor, $real, $this->payload('real', ['amount' => 1]))->assertOk()->assertJsonPath('total_points', 2147483647);
        $this->adjust($actor, $real, $this->payload('real', ['amount' => 1]))->assertUnprocessable();
    }

    public function test_reset_all_replay_after_new_credit_preserves_new_points(): void
    {
        $actor = $this->user('admin'); $owner = $this->user('demo'); $empty = $this->user('demo', 0);
        Sanctum::actingAs($actor); $payload = ['request_key' => (string) Str::uuid()];
        $first = $this->postJson('/api/admin/demo/reset-points', $payload)->assertOk()->assertJsonPath('reset_accounts', 1)->json();
        app(DemoWallet::class)->refund($owner, 15, 'later-credit', 'cashout', 1);
        $new = $this->user('demo', 20);
        $auditCount = DB::table('operational_audit_logs')->count();
        $legacyAuditCount = DB::table('admin_logs')->count();
        $this->assertSame($first, $this->postJson('/api/admin/demo/reset-points', $payload)->assertOk()->json());
        $this->assertSame($auditCount, DB::table('operational_audit_logs')->count());
        $this->assertSame($legacyAuditCount, DB::table('admin_logs')->count());
        $this->assertDatabaseCount('point_adjustment_operations', 1);
        $this->assertDatabaseCount('demo_points_history', 2);
        $this->assertSame(15, $owner->fresh()->demo_total_points);
        $this->assertSame(20, $new->fresh()->demo_total_points);
        $this->assertDatabaseCount('point_notices', 1);
        $this->assertDatabaseHas('point_notices', ['user_id' => $owner->id, 'points' => 100,
            'reason_code' => 'demo_reset', 'reason_text' => 'Demo points reset']);
        $this->assertSame(0, DB::table('point_notices')->where('user_id', $empty->id)->count());
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('reset_accounts', 2);
    }

    public function test_reset_all_key_payload_conflict(): void
    {
        $actor = $this->user('admin'); $key = (string) Str::uuid();
        Sanctum::actingAs($actor);
        $first = $this->postJson('/api/admin/demo/reset-points', ['request_key' => $key])->assertOk()->assertJsonPath('reset_accounts', 0)->json();
        $owner = $this->user('demo', 40);
        $this->assertSame($first, $this->postJson('/api/admin/demo/reset-points', ['request_key' => $key])->assertOk()->json());
        $this->assertSame(40, $owner->fresh()->demo_total_points);
        $this->adjust($actor, $owner, $this->payload('demo', ['request_key' => $key]))->assertConflict();
        Sanctum::actingAs($this->user('admin'));
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => $key])->assertConflict();
        $this->assertDatabaseCount('point_adjustment_operations', 1);
        $this->assertDatabaseCount('point_notices', 0);
    }

    public function test_same_key_current_reads_see_peer_commit_before_replay(): void
    {
        $actor = $this->user('admin');
        foreach (['real', 'demo', 'reset_all'] as $kind) {
            $owner = $this->user($kind === 'real' ? 'user' : 'demo');
            $payload = $this->payload($kind === 'real' ? 'real' : 'demo');
            $first = null;
            $this->afterStaleSnapshot(function ($peer) use ($actor, $owner, $payload, $kind, &$first) {
                $original = DB::getDefaultConnection();
                DB::setDefaultConnection($peer->getName());
                try {
                    $first = $kind === 'reset_all' ? app(DemoWallet::class)->resetAll($actor, $payload['request_key'])
                        : app(\App\Services\PointAdjustment::class)->adjust($actor, $owner, $payload['currency'], 'add', 50, null, null, null, $payload['request_key']);
                } finally { DB::setDefaultConnection($original); }
            }, function () use ($actor, $owner, $payload, $kind, &$first) {
                $result = $kind === 'reset_all' ? app(DemoWallet::class)->resetAll($actor, $payload['request_key'])
                    : app(\App\Services\PointAdjustment::class)->adjust($actor, $owner, $payload['currency'], 'add', 50, null, null, null, $payload['request_key']);
                $this->assertSame($first, $result);
            });
        }
        $this->assertDatabaseCount('point_adjustment_operations', 3);
    }

    public function test_reset_replay_skips_roster_locks_and_new_payout_guards(): void
    {
        $actor = $this->user('admin'); $owner = $this->user('demo'); $key = (string) Str::uuid();
        $timeout = DB::selectOne('SELECT @@innodb_lock_wait_timeout AS n')->n;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $first = null; $lockedPeer = null;
        try {
            $this->afterStaleSnapshot(function ($peer) use ($actor, $owner, $key, &$first, &$lockedPeer) {
                $original = DB::getDefaultConnection();
                DB::setDefaultConnection($peer->getName());
                try {
                    $first = app(DemoWallet::class)->resetAll($actor, $key);
                    $this->openPayout($owner);
                } finally { DB::setDefaultConnection($original); }
                $peer->beginTransaction(); $lockedPeer = $peer;
                $peer->table('users')->where('id', $owner->id)->lockForUpdate()->first();
            }, function () use ($actor, $key, &$first) {
                // The key is absent from our old snapshot AND its owner is locked.
                $this->assertSame($first, app(DemoWallet::class)->resetAll($actor, $key));
            });
        } finally {
            if ($lockedPeer && $lockedPeer->transactionLevel()) $lockedPeer->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $timeout);
        }
        $this->assertDatabaseCount('point_adjustment_operations', 1);
    }

    private function openPayout(User $owner): int
    {
        return DB::table('reward_redemptions')->insertGetId(['user_id' => $owner->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 10, 'ewallet_provider' => 'Simulated', 'payout_method' => 'simulated',
            'payout_status' => 'pending', 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_failed_reset_can_retry_same_key_after_settlement(): void
    {
        $actor = $this->user('admin'); $owner = $this->user('demo'); $payout = $this->openPayout($owner);
        Sanctum::actingAs($actor); $payload = ['request_key' => (string) Str::uuid()];
        $this->postJson('/api/admin/demo/reset-points', $payload)->assertConflict();
        foreach (['point_notices', 'point_adjustment_operations', 'demo_points_history', 'admin_logs', 'operational_audit_logs'] as $table) $this->assertDatabaseCount($table, 0);
        DB::table('reward_redemptions')->where('id', $payout)->update(['payout_status' => 'paid']);
        $this->postJson('/api/admin/demo/reset-points', $payload)->assertOk()->assertJsonPath('reset_accounts', 1);
    }

    public function test_suspended_unknown_and_kiosk_principals_cannot_adjust(): void
    {
        $actor = $this->user('admin'); $owner = $this->user();
        $this->adjust($owner, $owner, $this->payload('real'))->assertForbidden();
        User::whereKey($owner->id)->update(['account_role' => 'unknown']);
        $this->adjust($actor, $owner, $this->payload('real'))->assertUnprocessable();
        User::whereKey($actor->id)->update(['account_status' => 'suspended']);
        $this->adjust($actor, $owner, $this->payload('real'))->assertForbidden();
        // Exercise the controller's kiosk gate without requiring a physical machine.
        $request = \Illuminate\Http\Request::create('/', 'POST', $this->payload('real'));
        $request->setUserResolver(fn () => $actor); $request->attributes->set('via_kiosk_token', true);
        try { app(\App\Http\Controllers\AdminController::class)->adjustPoints($request, $owner->id); $this->fail('Kiosk must be refused'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->assertDatabaseCount('point_adjustment_operations', 0);
    }

    public function test_adjustment_rolls_back_if_notice_or_audit_fails(): void
    {
        $actor = $this->user('admin'); $owner = $this->user();
        foreach ([\App\Models\PointNotice::class, AdminLog::class] as $model) {
            $model::creating(fn () => throw new \RuntimeException('Deliberate storage failure'));
            try {
                $this->adjust($actor, $owner, $this->payload('real'))->assertStatus(500);
            } finally { $model::flushEventListeners(); }
            $this->assertSame(100, (int) $owner->fresh()->total_points);
            foreach (['points_history', 'point_notices', 'point_adjustment_operations', 'admin_logs', 'operational_audit_logs'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
        }
    }

    public function test_reset_rolls_back_all_owners_if_notice_or_audit_fails(): void
    {
        $actor = $this->user('admin'); $first = $this->user('demo'); $second = $this->user('demo', 25);
        Sanctum::actingAs($actor);
        foreach ([\App\Models\PointNotice::class, AdminLog::class] as $model) {
            $writes = 0;
            $model::creating(function () use (&$writes) { if (++$writes === 2) throw new \RuntimeException('Second owner write failed'); });
            try { $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertStatus(500); }
            finally { $model::flushEventListeners(); }
            $this->assertSame(100, $first->fresh()->demo_total_points);
            $this->assertSame(25, $second->fresh()->demo_total_points);
            foreach (['demo_points_history', 'point_notices', 'point_adjustment_operations', 'admin_logs', 'operational_audit_logs'] as $table) $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_unresolved_stored_key_refuses_replacement(): void
    {
        $actor = $this->user('admin'); $owner = $this->user(); $payload = $this->payload('real');
        $this->adjust($actor, $owner, $payload)->assertOk();
        DB::table('point_adjustment_operations')->where('request_key', $payload['request_key'])->update(['response_json' => null]);
        $this->adjust($actor, $owner, $payload)->assertConflict()->assertJsonPath('code', 'point_operation_unresolved');
        $this->assertSame(150, (int) $owner->fresh()->total_points);
        $this->assertDatabaseCount('point_notices', 1);
    }
}
