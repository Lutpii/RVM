<?php

namespace Tests\Feature\DemoRole;

use App\Models\AppSetting;
use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use App\Services\AccountRoleService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCreateAccountTest extends TestCase
{
    use DatabaseMigrations;

    public function test_account_sheets_receive_current_flag_counts_and_recipients(): void
    {
        $admin = $this->actor();
        Sanctum::actingAs($admin);
        $demo = app(AccountRoleService::class)->create($admin, $this->input('demo'));
        $this->getJson('/api/admin/users?search=absent')->assertOk()
            ->assertJsonPath('demo_role.enabled', true)->assertJsonPath('demo_role.account_count', 1);
        $this->getJson('/api/admin/users/'.$demo->id)->assertOk()
            ->assertJsonPath('user.saved_recipients_count', 0);
        \App\Models\UserPayoutAccount::create(['user_id' => $demo->id, 'destination_type' => 'ewallet',
            'provider' => 'GrabPay', 'account' => '0123456789']);
        \App\Models\UserPayoutAccount::create(['user_id' => $admin->id, 'destination_type' => 'ewallet',
            'provider' => 'GrabPay', 'account' => '0123456780']);
        $this->getJson('/api/admin/users/'.$demo->id)->assertOk()
            ->assertJsonPath('user.saved_recipients_count', 1);
        AppSetting::where('key', 'demo_role')->update(['value' => json_encode(['enabled' => false])]);
        $this->getJson('/api/admin/users')->assertOk()->assertJsonPath('demo_role.enabled', false);
    }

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
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => ['enabled' => true]]);
    }

    private function actor(string $role = 'admin'): User
    {
        return User::create(['name' => 'Admin', 'email' => Str::uuid().'@test.local',
            'password_hash' => bcrypt('password'), 'role' => $role, 'is_verified' => 1]);
    }

    private function input(string $role = 'user'): array
    {
        return ['name' => 'Created member', 'email' => Str::uuid().'@test.local',
            'password' => 'initial-password', 'password_confirmation' => 'initial-password', 'role' => $role];
    }

    public function test_admin_creates_user_admin_and_demo_accounts(): void
    {
        $actor = $this->actor();
        Sanctum::actingAs($actor);
        foreach (['user', 'admin', 'demo'] as $role) {
            $input = $this->input($role);
            $response = $this->postJson('/api/admin/users', $input + ['total_points' => 900,
                'demo_total_points' => 900, 'must_change_password' => false, 'account_status' => 'suspended']);
            $response->assertCreated()->assertJsonPath('user.account_role', $role)
                ->assertJsonPath('user.must_change_password', true);
            $user = User::where('email', $input['email'])->firstOrFail();
            $this->assertSame($role === 'admin' ? 'admin' : 'user', $user->role);
            $this->assertTrue(Hash::check('initial-password', $user->password_hash));
            $this->assertSame(0, (int) $user->total_points);
            $this->assertSame(0, $user->demo_total_points);
            $this->assertSame('active', $user->account_status);
            $this->assertEquals(1, $user->is_verified);
            $this->assertArrayNotHasKey('password_hash', $response->json('user'));
            $this->assertDatabaseHas('operational_audit_logs', ['actor_id' => $actor->id, 'action' => 'account_created']);
        }
        Mail::assertNothingSent();
        $this->assertStringNotContainsString('initial-password', DB::table('operational_audit_logs')->get()->toJson());
    }

    public function test_demo_creation_refused_when_flag_off(): void
    {
        Sanctum::actingAs($this->actor());
        AppSetting::whereKey('demo_role')->update(['value' => json_encode(['enabled' => false])]);
        $this->postJson('/api/admin/users', $this->input('demo'))->assertForbidden()->assertJsonPath('code', 'demo_role_disabled');
        $this->assertDatabaseCount('users', 1);
        $this->postJson('/api/admin/users', $this->input('user'))->assertCreated();
    }

    public function test_non_admin_kiosk_and_stale_admin_cannot_create(): void
    {
        Sanctum::actingAs($this->actor('user'));
        $this->postJson('/api/admin/users', $this->input())->assertForbidden();
        $actor = $this->actor();
        $machine = RvmMachine::create(['machine_code' => 'CREATE-M', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'CREATE-QR', 'kiosk_token' => 'CREATE-KIOSK',
            'status' => 'scanned', 'scanned_by' => $actor->id, 'expires_at' => now()->addHour()]);
        Sanctum::actingAs($actor);
        $this->withHeader('X-Kiosk-Token', 'CREATE-KIOSK')->postJson('/api/admin/users', $this->input())->assertForbidden();
        $this->flushHeaders();
        // Establish an old snapshot, then demote through a committed peer connection.
        config(['database.connections.role_peer' => config('database.connections.mysql')]);
        DB::beginTransaction();
        try {
            DB::table('users')->count();
            DB::connection('role_peer')->table('users')->where('id', $actor->id)->update(['account_role' => 'user']);
            Sanctum::actingAs($actor);
            $this->postJson('/api/admin/users', $this->input())->assertForbidden();
        } finally {
            DB::rollBack();
            DB::purge('role_peer');
        }
        $this->assertDatabaseCount('users', 2);
        User::whereKey($actor->id)->update(['account_role' => 'admin', 'account_status' => 'suspended']);
        Sanctum::actingAs($actor);
        $this->postJson('/api/admin/users', $this->input())->assertForbidden();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_created_account_gets_423_until_password_changed(): void
    {
        Sanctum::actingAs($this->actor());
        $input = $this->input();
        $this->postJson('/api/admin/users', $input)->assertCreated();
        $user = User::where('email', $input['email'])->firstOrFail();
        $this->postJson('/api/auth/login', ['email' => $input['email'], 'password' => 'initial-password'])
            ->assertOk()->assertJsonPath('user.must_change_password', true);
        Sanctum::actingAs($user);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.must_change_password', true);
        foreach ([['GET', '/api/user/profile', []], ['PUT', '/api/user/profile', ['name' => 'Bypass']],
            ['POST', '/api/user/redeem', []], ['POST', '/api/sessions/start', []]] as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertStatus(423)->assertJsonPath('code', 'password_change_required');
        }
        $this->putJson('/api/user/password', ['current_password' => 'wrong', 'new_password' => 'different-password',
            'new_password_confirmation' => 'different-password'])->assertStatus(422);
        $this->assertTrue($user->fresh()->must_change_password);
        $this->putJson('/api/user/password', ['current_password' => 'initial-password', 'new_password' => 'different-password',
            'new_password_confirmation' => 'different-password'])->assertOk();
        $this->assertFalse($user->fresh()->must_change_password);
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/user/profile')->assertOk();
        foreach (['/api/auth/logout', '/api/auth/logout-all'] as $url) {
            $user->forceFill(['must_change_password' => true])->save();
            Sanctum::actingAs($user);
            $this->postJson($url)->assertOk();
        }
    }

    public function test_validation_errors_are_per_field(): void
    {
        $actor = $this->actor();
        Sanctum::actingAs($actor);
        $this->postJson('/api/admin/users', ['name' => str_repeat('x', 101), 'email' => 'bad', 'phone' => str_repeat('1', 21),
            'password' => 'short', 'role' => 'root'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'phone', 'password', 'role']);
        $this->postJson('/api/admin/users', array_replace($this->input(), ['email' => $actor->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_system_creation_forces_demo_and_audits_principal(): void
    {
        $user = app(AccountRoleService::class)->createSystem('booth-run', $this->input('admin'));
        $this->assertSame('demo', $user->effectiveRole());
        $this->assertSame('user', $user->role);
        $this->assertDatabaseHas('operational_audit_logs', ['principal' => 'system:booth-run', 'actor_id' => null, 'action' => 'account_created']);
        Mail::assertNothingSent();
    }

    public function test_new_account_messages_have_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['password_change_required', 'demo_role_disabled', 'account_created', 'admin_required'] as $key) {
                $this->assertTrue(app('translator')->hasForLocale('messages.'.$key, $locale), $locale.':'.$key);
            }
        }
    }
}
