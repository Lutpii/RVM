<?php

namespace Tests\Feature\DemoRole;

use App\Models\AppSetting;
use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\SettingsStore;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\CashOutSettings;
use App\Support\DemoRoleFlag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EffectiveRoleTest extends TestCase
{
    use \Tests\Feature\Concerns\DrivesDemoKiosk;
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
        config(['services.otp_enabled' => false, 'rvm.machine_auth_enforce' => false]);
    }

    private function user(string $legacy = 'user', ?string $role = null): User
    {
        $user = User::create(['name' => 'Member', 'email' => uniqid() . '@test.local',
            'role' => $legacy, 'password_hash' => bcrypt('password'), 'is_verified' => 1,
            'total_points' => 10000])->forceFill(['account_role' => $role]);
        $user->save();
        return $user;
    }

    public function test_effective_role_prefers_account_role(): void
    {
        $cases = [
            ['admin', null, 'admin', false, true, true],
            ['user', null, 'user', false, false, true],
            ['admin', 'demo', 'demo', true, false, true],
            ['user', 'admin', 'admin', false, true, true],
            ['admin', 'future', 'unknown', false, false, false],
            ['admin', '', 'unknown', false, false, false],
            ['admin', 'Admin', 'unknown', false, false, false],
            ['admin', 'admin ', 'unknown', false, false, false],
        ];
        foreach ($cases as [$legacy, $override, $want, $demo, $admin, $earn]) {
            $user = $this->user($legacy, $override);
            $this->assertSame($want, $user->effectiveRole());
            $this->assertSame($demo, $user->isDemo());
            $this->assertSame($admin, $user->isAdminRole());
            $this->assertSame($earn, $user->canEarnOrSpend());
            $this->assertTrue(User::query()->effectiveRole($want)->whereKey($user->id)->exists());
            foreach (array_diff(['user', 'admin', 'demo', 'unknown'], [$want]) as $other) {
                $this->assertFalse(User::query()->effectiveRole($other)->whereKey($user->id)->exists());
            }
        }
        $this->assertSame(0, User::query()->effectiveRole('typo')->count());
        $promoted = $this->user('user', 'admin');
        Sanctum::actingAs($promoted);
        $this->getJson('/api/admin/users')->assertOk();
        Sanctum::actingAs($this->user('admin', 'demo'));
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public static function refusedRoutes(): array
    {
        return [['admin'], ['cashout'], ['voucher'], ['session'], ['credit']];
    }

    /** @dataProvider refusedRoutes */
    public function test_unknown_role_fails_closed_on_admin_spend_and_credit_routes(string $path): void
    {
        $user = $this->user('admin', 'future');
        Sanctum::actingAs($user);
        AppSetting::create(['key' => 'cash_out', 'version' => 1, 'value' => [
            'points_per_unit' => 100, 'rm_per_unit' => 1, 'min_points' => 500,
            'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => true,
        ]]);
        $machine = RvmMachine::create(['machine_code' => 'ROLE-M', 'name' => 'M',
            'location_name' => 'Lobby', 'status' => 'active', 'is_demo' => true]);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'ROLEQR',
            'scanned_by' => $user->id, 'status' => 'scanned', 'expires_at' => now()->addHour()]);
        $reward = RewardItem::create(['name' => 'Reward', 'points_cost' => 100, 'stock' => 5, 'is_active' => true]);
        if ($path === 'admin') $this->getJson('/api/admin/users')->assertForbidden();
        if ($path === 'cashout') $this->postJson('/api/user/redeem', ['operation_id' => (string) \Illuminate\Support\Str::uuid(),
            'points' => 500, 'settings_version' => 1, 'destination_type' => 'ewallet',
            'provider' => 'GrabPay', 'account' => '0123456789'])->assertForbidden();
        if ($path === 'voucher') $this->postJson('/api/user/reward-items/' . $reward->id . '/redeem')->assertForbidden();
        if ($path === 'session') $this->postJson('/api/sessions/start', ['machine_id' => $machine->id, 'qr_token' => 'ROLEQR'])->assertForbidden();
        $session = RecyclingSession::create(['session_code' => 'ROLE-SESSION', 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 10000]);
        $item = SessionItem::create(['session_id' => $session->id, 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => SessionItem::CLASSIFIED, 'material' => 'aluminum',
            'quoted_points' => 15]);
        // A normal account drives a demo-booth session through the kiosk, never its phone token.
        if ($path === 'credit') $this->onDemoKiosk($session)->postJson('/api/transactions/complete', ['session_code' => $session->session_code,
            'item_id' => $item->id])->assertForbidden();
        $this->assertSame(10000, (int) $user->fresh()->total_points);
        $this->assertSame(5, (int) $reward->fresh()->stock);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_register_google_and_profile_ignore_role_and_balance_fields(): void
    {
        $attack = ['role' => 'admin', 'account_role' => 'demo', 'total_points' => 90000,
            'demo_total_points' => 90000, 'must_change_password' => true,
            'is_verified' => 1, 'account_status' => 'suspended', 'google_id' => 'injected'];
        $this->postJson('/api/auth/register', $attack + ['name' => 'Public', 'email' => 'public@test.local',
            'password' => 'password', 'password_confirmation' => 'password'])->assertCreated();
        $registered = User::where('email', 'public@test.local')->firstOrFail();
        $this->assertPublicUser($registered);
        Sanctum::actingAs($registered);
        $this->putJson('/api/user/profile', $attack + ['name' => 'Renamed'])->assertOk();
        $this->assertSame('Renamed', $registered->fresh()->name);
        $this->assertPublicUser($registered->fresh());

        $google = (new GoogleUser())->map(['id' => 'trusted-google', 'name' => 'Google',
            'email' => 'google@test.local', 'avatar' => null]);
        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('setHttpClient')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        Cache::put('oauth_state:role-state', ['nonce' => 'role-nonce', 'frontend' => 'https://rvm.test'], 600);
        $this->withCookie('oauth_nonce', 'role-nonce')->get('/auth/google/callback?' . http_build_query(
            $attack + ['state' => 'role-state', 'code' => 'google-code']))->assertRedirectContains('/#/auth/callback?code=');
        $created = User::where('google_id', 'trusted-google')->firstOrFail();
        $this->assertPublicUser($created);
        // A returning Google identity must also retain its server-owned override and balances.
        $created->forceFill(['account_role' => 'demo', 'demo_total_points' => 42, 'must_change_password' => true])->save();
        Cache::put('oauth_state:role-state', ['nonce' => 'role-nonce', 'frontend' => 'https://rvm.test'], 600);
        $this->withCookie('oauth_nonce', 'role-nonce')->get('/auth/google/callback?' . http_build_query(
            $attack + ['state' => 'role-state', 'code' => 'google-code']))->assertRedirectContains('/#/auth/callback?code=');
        $this->assertSame('demo', $created->fresh()->account_role);
        $this->assertSame(42, $created->fresh()->demo_total_points);
        $this->assertTrue($created->fresh()->must_change_password);
    }

    private function assertPublicUser(User $user): void
    {
        $this->assertSame('user', $user->role);
        $this->assertNull($user->account_role);
        $this->assertSame(0, (int) $user->total_points);
        $this->assertSame(0, $user->demo_total_points);
        $this->assertFalse($user->must_change_password);
        $this->assertNotSame('suspended', $user->account_status);
    }

    public function test_me_reports_effective_role_demo_balance_and_password_flag(): void
    {
        $user = $this->user('user', 'demo');
        $user->forceFill(['demo_total_points' => 123, 'must_change_password' => true])->save();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.role', 'demo')->assertJsonPath('user.demo_total_points', 123)
            ->assertJsonPath('user.must_change_password', true);
        Sanctum::actingAs($user);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.role', 'demo')
            ->assertJsonPath('user.demo_total_points', 123)->assertJsonPath('user.must_change_password', true);
        // Forced password change: the profile stays closed until the password is changed.
        $this->getJson('/api/user/profile')->assertStatus(423)->assertJsonPath('code', 'password_change_required');
        $this->putJson('/api/user/password', ['current_password' => 'password',
            'new_password' => 'NewPassw0rd!', 'new_password_confirmation' => 'NewPassw0rd!'])->assertOk();
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/user/profile')->assertOk()->assertJsonPath('user.role', 'demo')
            ->assertJsonPath('user.demo_total_points', 123)->assertJsonPath('user.must_change_password', false);
    }

    public function test_demo_flag_is_live_allowlisted_and_audited_for_cli_and_admin(): void
    {
        $a = $this->user('user', 'demo');
        $b = $this->user('user', 'demo');
        $this->assertFalse(DemoRoleFlag::enabled());
        $this->assertFalse(DemoRoleFlag::allows($a));
        $this->assertFalse(DemoRoleFlag::ticksEnabled());
        DemoRoleFlag::set(['enabled' => true, 'allow_user_ids' => [$a->id], 'ticks_enabled' => true], null, 'system:cli:test-host');
        $this->assertTrue(DemoRoleFlag::allows($a));
        $this->assertFalse(DemoRoleFlag::allows($b));
        $this->assertTrue(DemoRoleFlag::ticksEnabled());
        $this->assertDatabaseHas('operational_audit_logs', ['principal' => 'system:cli:test-host', 'actor_id' => null]);
        $this->assertDatabaseCount('admin_logs', 0);
        $admin = $this->user('user', 'admin');
        DemoRoleFlag::set(['allow_user_ids' => []], $admin, 'user:' . $admin->id);
        $this->assertTrue(DemoRoleFlag::allows($b));
        $this->assertDatabaseHas('admin_logs', ['admin_id' => $admin->id, 'action' => 'demo_role_updated']);
        $this->assertDatabaseCount('operational_audit_logs', 2);
        DemoRoleFlag::set(['enabled' => false], null, 'system:cli:test-host');
        $this->assertFalse(DemoRoleFlag::allows($a));
        $this->assertFalse(DemoRoleFlag::ticksEnabled());
        $this->assertTrue(app(SettingsStore::class)->get('demo_role')['ticks_enabled']);
    }

    public function test_invalid_flag_change_does_not_write_settings_or_audits(): void
    {
        try {
            DemoRoleFlag::set(['allow_user_ids' => ['bad']], null, 'system:cli:test-host');
            $this->fail('Invalid account IDs must be refused');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertDatabaseMissing('app_settings', ['key' => 'demo_role']);
        $this->assertDatabaseCount('operational_audit_logs', 0);
    }

    public function test_cashout_settings_authorizes_the_effective_locked_role(): void
    {
        $admin = $this->user('user', 'admin');
        $settings = app(CashOutSettings::class);
        $values = ['points_per_unit' => 100, 'rm_per_unit' => 1, 'min_points' => 500];
        $this->assertTrue($settings->save($values, $admin)['confirmed']);
        User::whereKey($admin->id)->update(['account_role' => 'demo']);
        try {
            $settings->save($values, $admin); // stale authenticated admin must lose authorization
            $this->fail('A stale admin must not save settings');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('admin_logs', 1);
    }

    public function test_cashout_claim_authorizes_the_effective_locked_role(): void
    {
        $admin = $this->user('user', 'admin');
        $owner = $this->user();
        $make = fn () => $this->realRedemption(['user_id' => $owner->id, 'reward_name' => 'Cash',
            'points_spent' => 500, 'amount_sen' => 500, 'ewallet_provider' => 'GrabPay',
            'payout_status' => 'pending', 'payout_method' => 'manual', 'provenance' => 'live']);
        $service = app(CashOutService::class);
        $row = $make();
        $result = $service->claim($row, $admin, (string) \Illuminate\Support\Str::uuid());
        $this->assertSame('processing', $result['status']);
        $other = $make();
        User::whereKey($admin->id)->update(['account_role' => 'demo']);
        try {
            $service->claim($other, $admin, (string) \Illuminate\Support\Str::uuid());
            $this->fail('A stale admin must not claim cash-outs');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('pending', $other->fresh()->payout_status);
    }

    public function test_flag_set_rechecks_actor_and_refusal_keeps_settings_and_audits(): void
    {
        $admin = $this->user('admin');
        User::whereKey($admin->id)->update(['account_role' => 'demo']);
        try {
            DemoRoleFlag::set(['enabled' => true], $admin, 'user:' . $admin->id);
            $this->fail('A stale admin must not enable demo writes');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertFalse(DemoRoleFlag::enabled());
        $this->assertDatabaseCount('operational_audit_logs', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }
}
