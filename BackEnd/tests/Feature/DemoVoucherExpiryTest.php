<?php

namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\User;
use App\Services\DemoDataGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoVoucherExpiryTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Kuala_Lumpur';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::create(['name' => 'Demo Holder', 'email' => Str::uuid().'@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 1000]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => 1000])->save();
        return $user;
    }

    public function test_expiry_policy_matrix(): void
    {
        $issued = Carbon::parse('2026-12-04 08:00', self::TZ);
        Carbon::setTestNow($issued);
        $owner = $this->user('demo');
        $item = RewardItem::create(['name' => 'Coffee', 'points_cost' => 300, 'stock' => 3, 'is_active' => true]);
        Sanctum::actingAs($owner, ['*']);
        $json = $this->postJson("/api/user/reward-items/{$item->id}/redeem")->assertOk()
            ->assertJsonPath('redemption.status', 'simulated')
            ->assertJsonPath('redemption.expires_at', '2026-12-18T00:00:00Z')->json('redemption');

        $admin = $this->user('admin');
        Carbon::setTestNow($issued->copy()->addHours(336));
        $this->getJson("/api/vouchers/{$json['voucher_code']}")->assertJsonPath('voucher.status', 'simulated_expired')
            ->assertJsonPath('voucher.fulfillable', false);
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$json['voucher_code']}/use", ['scope' => 'demo'])->assertStatus(409)
            ->assertJsonPath('code', 'voucher_expired');
        // Simulated forfeit: no demo refund, no stock change.
        $this->assertSame(700, (int) $owner->fresh()->demo_total_points);
        $this->assertSame(3, (int) $item->fresh()->stock);

        Carbon::setTestNow($issued);
        Sanctum::actingAs($owner, ['*']);
        $used = $this->postJson("/api/user/reward-items/{$item->id}/redeem")->json('redemption');
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$used['voucher_code']}/use", ['scope' => 'demo'])->assertOk()
            ->assertJsonPath('voucher.status', 'simulated_used');
        Carbon::setTestNow($issued->copy()->addDays(30));
        $this->getJson("/api/vouchers/{$used['voucher_code']}")->assertJsonPath('voucher.status', 'simulated_used');
    }

    public function test_generator_issue_and_use_bounds(): void
    {
        $now = Carbon::parse('2026-11-10 15:00', self::TZ);
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', self::TZ));
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        AdminLog::create(['admin_id' => $admin->id, 'action' => 'update_user', 'target_type' => 'user', 'target_id' => 1,
            'details' => json_encode(['message' => 'real log'])]);
        RvmMachine::firstOrCreate(['machine_code' => 'RVM-001'], ['name' => 'RVM One', 'location_name' => 'Hall', 'status' => 'active']);
        RewardItem::create(['name' => 'Small', 'points_cost' => 200, 'is_active' => true]);

        app(DemoDataGenerator::class)->generate(30, $now, 42);

        $vouchers = RewardRedemption::whereNotNull('voucher_code')->get();
        $this->assertNotEmpty($vouchers);
        $this->assertNotEmpty($vouchers->whereNotNull('used_at'), 'Seed 42 must exercise generated use.');
        foreach ($vouchers as $voucher) {
            $this->assertNotNull($voucher->expires_at, 'Generated vouchers carry a deadline.');
            // UTC issue = synthetic redemption time; legacy created_at stays MYT.
            $this->assertTrue($voucher->expires_at->eq($voucher->created_at->copy()->addHours(336)), $voucher->voucher_code);
            if ($voucher->used_at) {
                $this->assertTrue($voucher->created_at->lte($voucher->used_at));
                $this->assertTrue($voucher->used_at->lt($voucher->expires_at));
            }
        }
        // The real clock is restored after the run.
        $this->assertTrue(\App\Support\VoucherPolicy::now()->eq(now()));
    }
}
