<?php

namespace Tests\Feature\DemoRole;

use App\Exceptions\PausedForMaintenance;
use App\Models\AppSetting;
use App\Models\CashOutNotification;
use App\Models\RecyclingSession;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\CashOut\CashOutService;
use App\Services\ItemCreditService;
use App\Services\PlatformCreditService;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\SessionController;
use Illuminate\Http\Request;
use App\Support\OpsPause;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OpsPauseTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\CashOut\MakesRedemptions;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config(['rvm.machine_auth_enforce' => false, 'services.otp_enabled' => false,
            'services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
    }

    private function user(string $role = 'user'): User
    {
        return User::create(['name' => 'Pause tester', 'email' => Str::uuid() . '@test.local',
            'role' => $role, 'is_verified' => 1, 'password_hash' => bcrypt('password'), 'total_points' => 10000]);
    }

    private function paused(): void
    {
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => true]]);
    }

    private function cashout(User $owner): RewardRedemption
    {
        return $this->realRedemption(['user_id' => $owner->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 500, 'amount_sen' => 500, 'cash_amount_rm' => '5.00',
            'payout_status' => 'pending', 'payout_method' => 'manual', 'provenance' => 'live',
            'destination_type' => 'bank', 'bank_code' => 'maybank', 'ewallet_provider' => 'Maybank',
            'ewallet_account' => '701234564821']);
    }

    public function test_pause_refuses_new_admissions_on_existing_write_routes(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $this->paused();
        Sanctum::actingAs($admin);
        $routes = [
            ['POST', '/admin/users', []],
            ['POST', '/admin/demo/reset-points', ['request_key' => (string) \Illuminate\Support\Str::uuid()]],
            ['POST', '/sessions/start', []],
            ['POST', '/transactions/complete', []],
            ['POST', '/transactions/capture-image', []],
            ['POST', '/transactions/classify', []],
            ['POST', '/transactions/weigh', []],
            ['POST', '/transactions/reject', []],
            ['POST', '/hardware/deposit', []],
            ['POST', '/hardware/session/start', []],
            ['POST', '/hardware/session/complete', []],
            ['POST', '/user/redeem', []],
            ['POST', '/user/reward-items/1/redeem', []],
            ['POST', '/admin/vouchers/PAUSE-VOUCHER/use', []],
            ['PUT', '/admin/users/' . $user->id, ['total_points' => 20]],
            ['POST', '/admin/users/' . $user->id . '/points/adjust', ['request_key' => (string) \Illuminate\Support\Str::uuid(), 'currency' => 'real', 'direction' => 'add', 'amount' => 10]],
            ['PUT', '/admin/users/' . $user->id, ['role' => 'admin']],
        ];
        foreach ($routes as [$method, $uri, $body]) {
            $this->json($method, '/api' . $uri, $body)->assertStatus(503)
                ->assertJsonPath('code', 'paused_for_maintenance');
        }
        $this->assertSame(10000, $user->fresh()->total_points);
        $this->assertSame('user', $user->fresh()->role);
        $this->assertDatabaseCount('recycling_sessions', 0);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('session_items', 0);
    }

    public function test_pause_keeps_cleanup_actions_open(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $owner = $this->user();
        $this->paused();
        $action = function ($row, $name, $data = []) {
            return $this->postJson('/api/admin/cash-outs/' . $row->id . '/' . $name,
                ['action_id' => (string) Str::uuid()] + $data)->assertOk();
        };
        $row = $this->cashout($owner);
        $token = $action($row, 'claim')->json('claim_token');
        $action($row, 'release', ['claim_token' => $token])->assertJsonPath('status', 'pending');
        $token = $action($row, 'claim')->json('claim_token');
        $action($row, 'needs-check', ['claim_token' => $token]);
        $action($row, 'resolve', ['claim_token' => $token, 'resolution' => 'release'])->assertJsonPath('status', 'pending');
        $action($row, 'reject', ['reason_code' => 'not_registered'])->assertJsonPath('status', 'rejected');
        $this->assertSame(10500, $owner->fresh()->total_points);
        $paid = $this->cashout($owner);
        $token = $action($paid, 'claim')->json('claim_token');
        $action($paid, 'paid', ['claim_token' => $token, 'reference' => 'PAUSE-PAID'])->assertJsonPath('status', 'paid');
    }

    public function test_pause_keeps_reads_login_logout_password_change(): void
    {
        $user = $this->user();
        $this->paused();
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/user/profile')->assertOk();
        $this->withToken($token)->putJson('/api/user/password', ['current_password' => 'password',
            'new_password' => 'changed-password', 'new_password_confirmation' => 'changed-password'])->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        Sanctum::actingAs($this->user('admin'));
        $this->putJson('/api/admin/users/' . $user->id, ['name' => 'Still editable'])->assertOk();
    }

    public function test_tick_skips_while_paused(): void
    {
        config(['platform.enabled' => true]);
        // Ticks are gated by the demo flag first (Tasks 10a/10b); turn them on so the pause check is reached.
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
        $this->paused();
        $this->artisan('platform:tick')->expectsOutput('Skipped: operations paused.')->assertExitCode(0);
        $this->assertDatabaseCount('compactor_batches', 0);
        $this->assertDatabaseCount('composter_deposits', 0);
    }

    public function test_pause_waits_for_an_admitted_writer(): void
    {
        // The peer must see committed fixtures, outside RefreshDatabase's wrapper.
        DB::rollBack();
        $default = DB::getDefaultConnection();
        config(['database.connections.ops_peer' => config('database.connections.' . $default)]);
        $peer = DB::connection('ops_peer');
        $timeout = DB::selectOne('SELECT @@innodb_lock_wait_timeout AS seconds')->seconds;
        try {
            OpsPause::set(false, null, 'system:cli:test');
            DB::setDefaultConnection('ops_peer');
            $peer->beginTransaction();
            OpsPause::assertOpen();
            DB::setDefaultConnection($default);
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                OpsPause::set(true, null, 'system:cli:test');
                $this->fail('Pause returned while an admitted writer still held the barrier.');
            } catch (QueryException $e) {
                $this->assertSame(1205, $e->errorInfo[1]);
            }
            $this->assertFalse(OpsPause::active());
            $this->assertDatabaseMissing('operational_audit_logs', ['action' => 'ops_paused']);
            $peer->commit();
            OpsPause::set(true, null, 'system:cli:test');
            $this->assertTrue(OpsPause::active());
            DB::transaction(function () {
                $this->expectException(PausedForMaintenance::class);
                OpsPause::assertOpen();
            });
        } finally {
            DB::setDefaultConnection($default);
            if ($peer->transactionLevel()) $peer->rollBack();
            DB::purge('ops_peer');
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . (int) $timeout);
            DB::table('operational_audit_logs')->whereIn('action', ['ops_paused', 'ops_resumed'])->delete();
            DB::table('app_settings')->where('key', 'ops')->delete();
            DB::beginTransaction();
        }
    }

    public function test_deposit_outcome_waits_for_the_barrier(): void
    {
        $owner = $this->user();
        $machine = RvmMachine::create(['machine_code' => Str::random(10), 'name' => 'Pause bin',
            'location_name' => 'Lobby', 'machine_type' => 'rvm', 'status' => 'active']);
        $session = RecyclingSession::create(['session_code' => 'RVM-' . Str::random(10), 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 0, 'started_at' => now()]);
        $item = $session->items()->create(['machine_id' => $machine->id, 'user_id' => $owner->id,
            'status' => SessionItem::DEPOSIT_PENDING, 'material' => 'plastic', 'confidence' => 0.9,
            'is_mock' => false, 'image_path' => 'captures/x.jpg', 'quoted_points' => 5,
            'deposit_job_id' => 'job-9', 'deposit_reserved_at' => now()]);
        $dropped = ['status' => 200, 'body' => ['job' => ['id' => 'job-9', 'status' => 'dropped']]];

        // The hardware answered, then the pause won before persistence.
        $this->paused();
        try {
            app(\App\Services\DepositVerifier::class)->recordState($item, 'job-9', $dropped);
            $this->fail('Expected the operations barrier');
        } catch (PausedForMaintenance) {
        }
        $this->assertSame(SessionItem::DEPOSIT_PENDING, $item->fresh()->status);

        // Cleanup stays open: stale reconciliation may still hand the item to an operator.
        $item->update(['deposit_reserved_at' => now()->subHour()]);
        app(\App\Services\DepositVerifier::class)->reconcileStale();
        $this->assertSame(SessionItem::NEEDS_CHECK, $item->fresh()->status);
    }

    public function test_pause_and_resume_are_audited_with_cli_principal(): void
    {
        $this->assertFalse(OpsPause::active());
        $this->artisan('rvm:ops --pause')->assertExitCode(0);
        $this->assertTrue(OpsPause::active());
        $this->artisan('rvm:ops --resume')->assertExitCode(0);
        $this->assertFalse(OpsPause::active());
        $rows = DB::table('operational_audit_logs')->orderBy('id')->get();
        $this->assertSame(['ops_paused', 'ops_resumed'], $rows->pluck('action')->all());
        foreach ($rows as $row) {
            $this->assertSame('system:cli:' . gethostname(), $row->principal);
            $this->assertNull($row->actor_id);
        }
        $this->assertSame(['paused' => false], json_decode($rows[0]->details, true)['before']);
        $this->assertSame(['paused' => true], json_decode($rows[0]->details, true)['after']);
        $this->artisan('rvm:ops --pause --resume')->assertExitCode(1);
        $this->assertFalse(OpsPause::active());
    }

    public static function directWriters(): array
    {
        return array_map(fn ($name) => [$name], ['cashout', 'credit', 'start', 'redeem', 'balance', 'role', 'create-account', 'change-role', 'reset-demo', 'adjust', 'use', 'compactor', 'composter']);
    }

    /** @dataProvider directWriters */
    public function test_barrier_refuses_direct_service_writes_without_middleware(string $writer): void
    {
        $owner = $this->user();
        $machine = RvmMachine::create(['machine_code' => 'PAUSE-M', 'name' => 'M',
            'location_name' => 'Lobby', 'status' => 'active', 'is_demo' => true]);
        $session = RecyclingSession::create(['session_code' => 'PAUSE-S', 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'status' => 'active', 'started_at' => now()]);
        $item = SessionItem::create(['session_id' => $session->id, 'machine_id' => $machine->id,
            'user_id' => $owner->id, 'status' => 'classified', 'material' => 'plastic', 'quoted_points' => 10]);
        $data = match ($writer) {
            'start' => ['machine_id' => $machine->id, 'qr_token' => 'PAUSE-QR'],
            'balance' => ['total_points' => 1], 'role' => ['role' => 'admin'], default => [],
        };
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => $owner);
        $this->paused();
        if (in_array($writer, ['compactor', 'composter'])) $machine->update(['machine_type' => $writer]);
        $this->expectException(PausedForMaintenance::class);
        match ($writer) {
            'create-account' => app(\App\Services\AccountRoleService::class)->create($owner, []),
            'change-role' => app(\App\Services\AccountRoleService::class)->changeRole($owner, $owner, 'demo'),
            'reset-demo' => app(\App\Services\DemoWallet::class)->resetAll($owner, (string) \Illuminate\Support\Str::uuid()),
            'adjust' => app(\App\Services\PointAdjustment::class)->adjust($owner, $owner, 'real', 'add', 10, null, null, null, (string) \Illuminate\Support\Str::uuid()),
            'cashout' => app(CashOutService::class)->create($owner, []),
            'credit' => app(ItemCreditService::class)->credit($session, $item->id, $machine),
            'start' => app(SessionController::class)->start($request),
            'redeem' => app(RewardController::class)->redeem($request, 1),
            'balance', 'role' => app(AdminController::class)->updateUser($request, $owner->id),
            'use' => app(AdminController::class)->useVoucher($request, 'PAUSE-VOUCHER'),
            'compactor' => app(PlatformCreditService::class)->creditCompactorBatch($owner, $machine, 1, 0, 0),
            'composter' => app(PlatformCreditService::class)->creditComposterDeposit($owner, $machine, 1.0),
        };
    }

    public function test_status_counts_drain_work_by_immutable_record_class(): void
    {
        $owner = $this->user();
        $machine = RvmMachine::create(['machine_code' => 'STATUS-M', 'name' => 'M', 'location_name' => 'Lobby', 'status' => 'active']);
        foreach ([['REAL', false, 'active', null], ['DEMO', true, 'completed', now()->subSeconds(119)],
            ['OLD', false, 'completed', now()->subSeconds(121)]] as [$code, $demo, $status, $ended]) {
            RecyclingSession::create(['session_code' => $code, 'machine_id' => $machine->id, 'user_id' => $owner->id,
                'status' => $status, 'started_at' => now()->subMinutes(5), 'ended_at' => $ended])
                ->forceFill(['is_demo' => $demo])->save();
        }
        foreach ([false, true, null] as $demo) {
            $row = $this->cashout($owner)->forceFill(['is_demo' => $demo, 'payout_status' => 'processing',
                'claimed_by' => $owner->id, 'claim_token' => (string) Str::uuid()]);
            $row->save();
            CashOutNotification::create(['redemption_id' => $row->id, 'channel' => 'email',
                'step' => 'mail', 'event' => 'created', 'status' => 'pending']);
        }
        $this->withoutMockingConsoleOutput();
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('rvm:ops', ['--status' => true]));
        $status = json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($status['paused']);
        $this->assertSame(['real' => 1, 'demo' => 0, 'quarantine' => 0, 'unresolved' => 0], $status['active_sessions']);
        $this->assertSame(['real' => 0, 'demo' => 1, 'quarantine' => 0, 'unresolved' => 0], $status['recently_ended_sessions']);
        $this->assertSame(['real' => 1, 'demo' => 1, 'quarantine' => 0, 'unresolved' => 1], $status['claimed_cash_outs']);
        $this->assertSame($status['claimed_cash_outs'], $status['pending_outbox']);
        $this->assertDatabaseCount('operational_audit_logs', 0);
    }

    public function test_ops_status_reports_suppressed_unsent_real_notices_until_recovery(): void
    {
        $owner = $this->user();
        $cash = $this->cashout($owner);
        foreach ([['pending', null], ['failed', null], ['sent', now()], ['pending', now()], ['sent', null]] as $i => [$state, $sentAt]) {
            $notice = CashOutNotification::create(['redemption_id' => $cash->id, 'channel' => 'email',
                'step' => ['send', 'edit', 'reply', 'mail', 'send'][$i], 'event' => 'created', 'status' => $state, 'sent_at' => $sentAt]);
            $notice->forceFill(['suppressed_at' => now()])->save();
        }
        foreach ([true, null] as $demo) {
            $other = $this->cashout($owner)->forceFill(['is_demo' => $demo]);
            $other->save();
            CashOutNotification::create(['redemption_id' => $other->id, 'channel' => 'email',
                'step' => 'mail', 'event' => 'created', 'status' => 'pending'])->forceFill(['suppressed_at' => now()])->save();
        }
        $this->withoutMockingConsoleOutput();
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('rvm:ops', ['--status' => true]));
        $status = json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('suppressed_real_outbox', $status);
        $this->assertSame(2, $status['suppressed_real_outbox']);
        $this->assertSame(0, $status['pending_outbox']['real']);
        $this->assertDatabaseCount('operational_audit_logs', 0);

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('rvm:demo-accounts', [
            '--annotate' => "redemption:{$cash->id}", '--as' => 'real', '--reason' => 'Verified', '--confirm' => true]));
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('rvm:ops', ['--status' => true]));
        $status = json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $status['suppressed_real_outbox']);
        $this->assertSame(1, $status['pending_outbox']['real']);
    }
}
