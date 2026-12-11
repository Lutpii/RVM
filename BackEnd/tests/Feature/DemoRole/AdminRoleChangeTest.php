<?php

namespace Tests\Feature\DemoRole;

use App\Models\AppSetting;
use App\Models\DemoPointsHistory;
use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Services\AccountRoleService;
use App\Services\DemoWallet;
use App\Support\RecordClass;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRoleChangeTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => ['enabled' => true]]);
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
    }

    private function user(string $role = 'user', int $real = 0, int $demo = 0): User
    {
        $user = new User(['name' => 'Member', 'email' => Str::uuid().'@test.local', 'password_hash' => bcrypt('password'),
            'role' => $role === 'admin' ? 'admin' : 'user', 'total_points' => $real, 'is_verified' => 1]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => $demo])->save();
        return $user;
    }

    private function edit(User $admin, User $target, array $input)
    {
        Sanctum::actingAs($admin);
        return $this->putJson('/api/admin/users/'.$target->id, $input);
    }

    private function adjustment(User $actor, User $target, string $currency, string $direction, int $amount)
    {
        Sanctum::actingAs($actor);
        return $this->postJson('/api/admin/users/'.$target->id.'/points/adjust', [
            'request_key' => (string) Str::uuid(), 'currency' => $currency, 'direction' => $direction,
            'amount' => $amount, 'reason_code' => 'deposit_correction']);
    }

    private function redemption(User $owner, bool $demo, bool $cash = false, array $extra = []): RewardRedemption
    {
        $row = new RewardRedemption($extra + ['user_id' => $owner->id, 'reward_name' => 'Test reward', 'points_spent' => 50,
            'voucher_code' => $cash ? null : ($demo ? 'DEMO-' : 'REAL-').Str::random(10),
            'ewallet_provider' => $cash ? 'Test' : null, 'ewallet_account' => $cash ? '0123456789' : null,
            'payout_method' => $demo ? 'simulated' : 'manual', 'payout_status' => $cash ? 'pending' : null]);
        $row->forceFill(['is_demo' => $demo])->save();
        return $row;
    }

    private function grant(User $owner): QrSession
    {
        $machine = RvmMachine::create(['machine_code' => Str::uuid(), 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        return QrSession::create(['machine_id' => $machine->id, 'qr_token' => Str::uuid(), 'kiosk_token' => Str::uuid(),
            'status' => 'scanned', 'scanned_by' => $owner->id, 'expires_at' => now()->addHour()]);
    }

    public function test_demo_to_user_zeroes_demo_points_and_keeps_history_demo(): void
    {
        $admin = $this->user('admin');
        $owner = $this->user('demo', 777);
        app(DemoWallet::class)->credit($owner, 120, 'test:credit', 'test', null);
        $row = $this->redemption($owner, true, true, ['payout_status' => 'paid']);
        $this->edit($admin, $owner, ['role' => 'user'])->assertOk();
        $this->assertSame('user', $owner->fresh()->effectiveRole());
        $this->assertSame(0, $owner->fresh()->demo_total_points);
        $this->assertSame(777, (int) $owner->fresh()->total_points);
        $this->assertSame([120, -120], DemoPointsHistory::where('user_id', $owner->id)->orderBy('id')->pluck('points_change')->all());
        $this->assertSame('demo', RecordClass::ofRedemption($row->fresh()));
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseHas('operational_audit_logs', ['action' => 'account_role_changed', 'actor_id' => $admin->id]);
    }

    public function test_user_to_demo_requires_zero_real_points(): void
    {
        $admin = $this->user('admin');
        $owner = $this->user('user', 1, 65);
        $this->edit($admin, $owner, ['role' => 'demo'])->assertUnprocessable()->assertJsonPath('code', 'role_change_points_not_zero');
        $owner->update(['total_points' => 0]);
        $real = $this->redemption($owner, false, true, ['payout_status' => 'paid']);
        $this->edit($admin, $owner, ['role' => 'demo'])->assertOk();
        $this->assertSame('demo', $owner->fresh()->effectiveRole());
        $this->assertSame(0, $owner->fresh()->demo_total_points);
        $this->assertSame('real', RecordClass::ofRedemption($real->fresh()));
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_user_to_demo_refused_with_unused_real_voucher(): void
    {
        $admin = $this->user('admin'); $owner = $this->user();
        $row = $this->redemption($owner, false);
        $this->edit($admin, $owner, ['role' => 'demo'])->assertUnprocessable()->assertJsonPath('code', 'role_change_unused_voucher');
        $row->update(['used_at' => now()]);
        $this->edit($admin, $owner, ['role' => 'demo'])->assertOk();
    }

    public function test_expired_unused_voucher_does_not_block_role_change(): void
    {
        $admin = $this->user('admin'); $owner = $this->user();
        $row = $this->redemption($owner, false);
        $row->forceFill(['expires_at' => now()->addMinute()])->save();
        $this->edit($admin, $owner, ['role' => 'demo'])->assertUnprocessable()->assertJsonPath('code', 'role_change_unused_voucher');
        $row->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->edit($admin, $owner, ['role' => 'demo'])->assertOk();
    }

    public function test_demo_to_user_refused_with_unused_simulated_voucher(): void
    {
        $admin = $this->user('admin'); $owner = $this->user('demo');
        // Positive evidence wins even when a stale marker says real.
        $row = $this->redemption($owner, true)->forceFill(['is_demo' => false]); $row->save();
        $this->edit($admin, $owner, ['role' => 'user'])->assertUnprocessable()->assertJsonPath('code', 'role_change_unused_voucher');
        $row->update(['used_at' => now()]);
        $this->edit($admin, $owner, ['role' => 'user'])->assertOk();
    }

    public function test_role_change_refusals_keep_tokens(): void
    {
        $admin = $this->user('admin');
        foreach (['user', 'demo'] as $role) {
            foreach (['active', 'grace', 'pending', 'processing'] as $blocker) {
                $owner = $this->user($role, 0, 70); $qr = $this->grant($owner);
                $token = $owner->createToken('browser')->accessToken;
                if (in_array($blocker, ['active', 'grace'])) {
                    $session = RecyclingSession::create(['session_code' => Str::random(16), 'user_id' => $owner->id,
                        'machine_id' => $qr->machine_id, 'status' => $blocker === 'active' ? 'active' : 'completed',
                        'started_at' => now()->subMinutes(5), 'ended_at' => $blocker === 'grace' ? now()->subSeconds(119) : null]);
                    if ($blocker === 'grace') SessionItem::create(['session_id' => $session->id, 'machine_id' => $qr->machine_id,
                        'user_id' => $owner->id, 'status' => 'dropped']);
                    $code = 'role_change_active_session';
                } else {
                    $this->redemption($owner, $role === 'demo', true, ['payout_status' => $blocker]);
                    $code = 'role_change_pending_request';
                }
                $this->edit($admin, $owner, ['role' => $role === 'demo' ? 'user' : 'demo'])->assertUnprocessable()->assertJsonPath('code', $code);
                $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
                $this->assertSame('scanned', $qr->fresh()->status);
                $this->assertSame($role, $owner->fresh()->effectiveRole());
                $this->assertSame(70, $owner->fresh()->demo_total_points);
            }
        }
    }

    public function test_successful_change_revokes_bearer_and_kiosk_grants(): void
    {
        $admin = $this->user('admin'); $owner = $this->user();
        $qr = $this->grant($owner); $owner->createToken('one'); $owner->createToken('two');
        $this->edit($admin, $owner, ['role' => 'admin'])->assertOk();
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertSame('expired', $qr->fresh()->status);
        $this->assertTrue($qr->fresh()->expires_at->lte(now()));
    }

    public function test_recipients_deleted_only_when_currency_changes(): void
    {
        $actor = $this->user('admin'); $target = $this->user();
        UserPayoutAccount::create(['user_id' => $target->id, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789']);
        foreach (['admin', 'user'] as $role) {
            $this->edit($actor, $target, ['role' => $role])->assertOk();
            $this->assertDatabaseCount('user_payout_accounts', 1);
        }
        $this->edit($actor, $target, ['role' => 'demo'])->assertOk();
        $this->assertDatabaseCount('user_payout_accounts', 0);
        UserPayoutAccount::create(['user_id' => $target->id, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789']);
        $this->edit($actor, $target, ['role' => 'user'])->assertOk();
        $this->assertDatabaseCount('user_payout_accounts', 0);
    }

    public function test_admin_demotion_refused_with_held_claims(): void
    {
        $actor = $this->user('admin'); $target = $this->user('admin');
        $this->redemption($this->user(), false, true, ['payout_status' => 'processing', 'claimed_by' => $target->id]);
        $token = $target->createToken('keep')->accessToken;
        $this->edit($actor, $target, ['role' => 'user'])->assertUnprocessable()->assertJsonPath('code', 'held_claims');
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_stale_admin_cannot_edit_balances(): void
    {
        $actor = $this->user('admin');
        config(['database.connections.role_peer' => config('database.connections.mysql')]);
        $owner = $this->user('user', 50); $demo = $this->user('demo', 0, 80);
        DB::beginTransaction();
        try {
            DB::table('users')->count();
            DB::connection('role_peer')->table('users')->where('id', $actor->id)->update(['account_role' => 'user']);
            foreach ([[$owner, ['total_points' => 500]], [$demo, ['demo_total_points' => 500]], [$owner, ['name' => 'Changed']]] as [$target, $input]) {
                $this->edit($actor, $target, $input)->assertForbidden();
                if (isset($input['total_points']) || isset($input['demo_total_points'])) {
                    $this->adjustment($actor, $target, $target->isDemo() ? 'demo' : 'real', 'add', 10)->assertForbidden();
                }
            }
        } finally { DB::rollBack(); DB::purge('role_peer'); }
        $this->assertSame(50, (int) $owner->fresh()->total_points);
        $this->assertSame(80, $demo->fresh()->demo_total_points);
        $this->assertSame('Member', $owner->fresh()->name);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_adjust_and_role_change_do_not_deadlock(): void
    {
        config(['database.connections.role_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('role_peer');
        $timeout = DB::selectOne('SELECT @@innodb_lock_wait_timeout AS n')->n;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            foreach ([true, false] as $actorFirst) {
                $first = $this->user($actorFirst ? 'admin' : 'demo', 0, 20);
                $second = $this->user($actorFirst ? 'demo' : 'admin', 0, 20);
                [$actor, $target] = $actorFirst ? [$first, $second] : [$second, $first];
                foreach (['adjust', 'role'] as $op) {
                    $peer->beginTransaction();
                    $peer->table('users')->where('id', $first->id)->lockForUpdate()->first();
                    try {
                        if ($op === 'adjust') app(\App\Services\PointAdjustment::class)->adjust($actor, $target, 'demo', 'remove', 10, 'misuse', null, null, (string) Str::uuid());
                        else app(AccountRoleService::class)->changeRole($actor, $target, 'user');
                        $this->fail('Lower user lock must block '.$op);
                    } catch (QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
                    finally { $peer->rollBack(); }
                    $this->assertSame('demo', $target->fresh()->effectiveRole());
                    $this->assertSame(20, $target->fresh()->demo_total_points);
                }
                // Both paths can finish once the same lower lock is released.
                $this->adjustment($actor, $target, 'demo', 'add', 5)->assertOk();
                $this->edit($actor, $target, ['role' => 'user'])->assertOk();
            }
        } finally {
            if ($peer->transactionLevel()) $peer->rollBack();
            DB::purge('role_peer'); DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $timeout);
        }
    }

    public function test_demo_admin_transitions_refused(): void
    {
        $actor = $this->user('admin');
        foreach ([['demo', 'admin'], ['admin', 'demo']] as [$from, $to]) {
            $target = $this->user($from);
            $this->edit($actor, $target, ['role' => $to])->assertUnprocessable()->assertJsonPath('code', 'role_change_not_allowed');
            $this->assertSame($from, $target->fresh()->effectiveRole());
        }
    }

    public function test_last_admin_and_self_demotion_refused_under_concurrency(): void
    {
        $actor = $this->user('admin'); $target = $this->user('admin');
        $this->edit($actor, $actor, ['role' => 'user'])->assertUnprocessable()->assertJsonPath('code', 'self_demotion');
        config(['database.connections.role_peer' => config('database.connections.mysql')]);
        DB::beginTransaction();
        try {
            DB::table('users')->count();
            DB::connection('role_peer')->table('users')->where('id', $actor->id)->update(['account_status' => 'suspended']);
            $this->edit($target, $target, ['role' => 'user'])->assertUnprocessable()->assertJsonPath('code', 'last_admin');
            $this->assertSame('admin', $target->fresh()->effectiveRole());
        } finally { DB::rollBack(); DB::purge('role_peer'); }
    }

    public function test_admin_cannot_edit_real_points_of_demo_account(): void
    {
        $admin = $this->user('admin'); $target = $this->user('demo', 999, 80);
        $this->adjustment($admin, $target, 'real', 'add', 1)->assertUnprocessable()->assertJsonPath('code', 'real_points_for_demo');
        $this->assertSame(999, (int) $target->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
        $this->adjustment($admin, $target, 'demo', 'add', 10)->assertOk();
        $this->assertSame(90, $target->fresh()->demo_total_points);
        $this->assertSame(10, DemoPointsHistory::firstOrFail()->points_change);
        $this->adjustment($admin, $this->user(), 'demo', 'add', 5)->assertUnprocessable()->assertJsonPath('code', 'demo_points_for_real');
    }

    public function test_role_and_balance_together_refused(): void
    {
        $actor = $this->user('admin'); $target = $this->user();
        $target->createToken('keep');
        foreach (['total_points', 'demo_total_points'] as $field) {
            $this->edit($actor, $target, ['role' => 'user', $field => 0])->assertUnprocessable()->assertJsonPath('code', 'legacy_balance_fields_not_supported');
        }
        $this->assertSame(1, $target->tokens()->count());
    }

    public function test_reset_endpoint_admin_only_audited_and_409_when_open(): void
    {
        $admin = $this->user('admin'); $demo = $this->user('demo', 900, 100);
        $real = $this->user('user', 800);
        Sanctum::actingAs($real);
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/demo/reset-points')->assertUnprocessable();
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => 'invalid'])->assertUnprocessable();
        $row = $this->redemption($demo, true, true);
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'simulated_cash_outs_open')->assertJsonPath('open', 1);
        $this->assertSame(100, $demo->fresh()->demo_total_points);
        $this->assertDatabaseCount('operational_audit_logs', 0);
        $row->update(['payout_status' => 'paid']);
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('reset_accounts', 1);
        $this->assertSame(0, $demo->fresh()->demo_total_points);
        $this->assertSame(900, (int) $demo->fresh()->total_points);
        $this->assertSame(800, (int) $real->fresh()->total_points);
        $this->assertDatabaseHas('operational_audit_logs', ['action' => 'demo_points_reset_all', 'actor_id' => $admin->id]);
        $this->postJson('/api/admin/demo/reset-points', ['request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('reset_accounts', 0);
    }

    public function test_grace_only_blocks_unfinished_items_and_expires_after_120_seconds(): void
    {
        $this->freezeTime(); $admin = $this->user('admin');
        foreach ([['credited', 119], ['rejected', 119], ['dropped', 121]] as [$status, $seconds]) {
            $target = $this->user(); $qr = $this->grant($target);
            $session = RecyclingSession::create(['session_code' => Str::random(16), 'user_id' => $target->id,
                'machine_id' => $qr->machine_id, 'status' => 'completed', 'started_at' => now()->subMinutes(5), 'ended_at' => now()->subSeconds($seconds)]);
            SessionItem::create(['session_id' => $session->id, 'machine_id' => $qr->machine_id, 'user_id' => $target->id, 'status' => $status]);
            $this->edit($admin, $target, ['role' => 'demo'])->assertOk();
        }
    }

    public function test_role_messages_have_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['role_change_points_not_zero', 'role_change_pending_request', 'role_change_unused_voucher',
                'role_change_active_session', 'role_change_not_allowed', 'last_admin', 'self_demotion', 'held_claims',
                'role_and_balance_together', 'real_points_for_demo', 'demo_points_for_real', 'demo_points_reset_all',
                'simulated_cash_outs_open', 'account_role_changed', 'demo_points_adjustment',
                'legacy_balance_fields_not_supported', 'invalid_points', 'invalid_point_reason', 'point_adjustment_conflict',
                'insufficient_points', 'admin_required', 'owner_not_found', 'point_operation_unresolved'] as $key) {
                $this->assertTrue(app('translator')->hasForLocale('messages.'.$key, $locale), $locale.':'.$key);
            }
        }
    }

    public function test_flag_off_refuses_new_demo_role_but_allows_demo_exit_and_admin_adjustment(): void
    {
        $actor = $this->user('admin'); $real = $this->user(); $demo = $this->user('demo', 99, 80);
        AppSetting::whereKey('demo_role')->update(['value' => json_encode(['enabled' => false])]);
        $token = $real->createToken('keep')->accessToken;
        $this->edit($actor, $real, ['role' => 'demo'])->assertForbidden()->assertJsonPath('code', 'demo_role_disabled');
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
        $this->adjustment($actor, $demo, 'demo', 'remove', 20)->assertOk();
        $this->edit($actor, $demo, ['role' => 'user'])->assertOk();
        $this->assertSame(0, $demo->fresh()->demo_total_points);
        $this->assertSame(99, (int) $demo->fresh()->total_points);
    }

    public function test_role_change_sees_obligation_committed_after_snapshot(): void
    {
        $actor = $this->user('admin'); $target = $this->user();
        $row = $this->redemption($target, false, true, ['payout_status' => 'paid']);
        config(['database.connections.role_peer' => config('database.connections.mysql')]);
        DB::beginTransaction();
        try {
            DB::table('reward_redemptions')->count();
            DB::connection('role_peer')->table('reward_redemptions')->where('id', $row->id)->update(['payout_status' => 'pending']);
            $this->edit($actor, $target, ['role' => 'demo'])->assertUnprocessable()->assertJsonPath('code', 'role_change_pending_request');
            $this->assertSame('user', $target->fresh()->effectiveRole());
        } finally { DB::rollBack(); DB::purge('role_peer'); }
    }
}
