<?php

namespace Tests\Feature;

use App\Casts\UtcDateTime;
use App\Models\PointsHistory;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Support\VoucherPolicy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoucherExpiryTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Kuala_Lumpur';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $extra = []): User
    {
        return User::create(array_merge(['name' => 'Voucher Holder', 'email' => Str::uuid().'@test.local',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 1000], $extra));
    }

    private function redeem(User $user, int $stock = 5): array
    {
        $item = RewardItem::create(['name' => 'Coffee', 'points_cost' => 300, 'stock' => $stock, 'is_active' => true]);
        Sanctum::actingAs($user, ['*']);
        return [$item, $this->postJson("/api/user/reward-items/{$item->id}/redeem")->assertOk()->json('redemption')];
    }

    public function test_utc_roundtrip(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04T08:00:00+08:00'));
        [, $json] = $this->redeem($this->user());

        $this->assertSame('2026-12-18T00:00:00Z', $json['expires_at']);
        $row = RewardRedemption::findOrFail($json['id']);
        $this->assertSame('2026-12-18 00:00:00', DB::table('reward_redemptions')->where('id', $row->id)->value('expires_at'));
        $this->assertSame('2026-12-18 08:00', $row->expires_at->setTimezone(self::TZ)->format('Y-m-d H:i'));
        // Legacy application timestamps stay in the app zone (MYT).
        $this->assertSame('2026-12-04 08:00:00', DB::table('reward_redemptions')->where('id', $row->id)->value('created_at'));

        $cast = new UtcDateTime();
        $this->assertSame('2026-12-18 00:00:00', $cast->set($row, 'expires_at', '2026-12-18T08:00:00+08:00', []));
        $this->assertSame('2026-12-18 00:00:00', $cast->set($row, 'expires_at', Carbon::parse('2026-12-18 08:00', self::TZ), []));
        $this->assertNull($cast->set($row, 'expires_at', null, []));
        $this->assertNull($cast->get($row, 'expires_at', null, []));
        $this->assertNull($cast->serialize($row, 'expires_at', null, []));
        $this->expectException(\InvalidArgumentException::class);
        $cast->set($row, 'expires_at', '2026-12-18 00:00:00', []);
    }

    public function test_expiry_policy_matrix(): void
    {
        $issued = Carbon::parse('2026-12-04 08:00', self::TZ);
        Carbon::setTestNow($issued);
        $owner = $this->user();
        [$item, $json] = $this->redeem($owner);
        $deadline = $issued->copy()->addHours(VoucherPolicy::VALID_HOURS);
        $this->assertSame(336, VoucherPolicy::VALID_HOURS);
        $code = $json['voucher_code'];

        Carbon::setTestNow($deadline->copy()->subSecond());
        $this->getJson("/api/vouchers/$code")->assertOk()->assertJsonPath('voucher.status', 'valid')
            ->assertJsonPath('voucher.fulfillable', true)->assertJsonPath('voucher.expires_at', '2026-12-18T00:00:00Z');

        // Exact deadline is already expired.
        Carbon::setTestNow($deadline);
        $this->getJson("/api/vouchers/$code")->assertOk()->assertJsonPath('voucher.status', 'expired')
            ->assertJsonPath('voucher.fulfillable', false);
        $admin = $this->user(['role' => 'admin']);
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/admin/vouchers/$code/use")->assertStatus(409)
            ->assertJsonPath('code', 'voucher_expired')->assertJsonPath('voucher.status', 'expired');
        $this->assertNull(RewardRedemption::where('voucher_code', $code)->value('used_at'));
        // Forfeited: no refund, no restock, no extra ledger row.
        $this->assertSame(700, (int) $owner->fresh()->total_points);
        $this->assertSame(4, (int) $item->fresh()->stock);
        $this->assertSame(1, PointsHistory::where('user_id', $owner->id)->count());

        // Used before the deadline stays Used after it.
        Carbon::setTestNow($issued);
        [, $second] = $this->redeem($owner);
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$second['voucher_code']}/use")->assertOk()->assertJsonPath('voucher.status', 'used');
        Carbon::setTestNow($deadline->copy()->addDay());
        $this->getJson("/api/vouchers/{$second['voucher_code']}")->assertJsonPath('voucher.status', 'used');

        // Legacy rows without a deadline never expire and say so.
        $legacy = RewardRedemption::create(['user_id' => $owner->id, 'reward_item_id' => $item->id, 'reward_name' => 'Coffee',
            'points_spent' => 300, 'voucher_code' => 'RVM-LEGA-CY22']);
        $legacy->forceFill(['is_demo' => false])->save();
        $this->getJson('/api/vouchers/RVM-LEGA-CY22')->assertJsonPath('voucher.status', 'valid')
            ->assertJsonPath('voucher.expires_at', null)->assertJsonPath('voucher.fulfillable', true);

        // Unavailable (quarantined) beats expired.
        $quarantined = RewardRedemption::findOrFail($json['id']);
        DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions', 'entity_id' => $quarantined->id,
            'revision' => 1, 'classification' => 'quarantine', 'reason' => 'test', 'created_at' => now()]);
        $this->assertSame('unavailable', VoucherPolicy::status($quarantined->fresh())['status']);
    }

    public function test_use_samples_time_after_lock_waits(): void
    {
        $issued = Carbon::parse('2026-12-04 08:00', self::TZ);
        Carbon::setTestNow($issued);
        [, $json] = $this->redeem($this->user());
        $deadline = $issued->copy()->addHours(336);
        $admin = $this->user(['role' => 'admin']);

        // The request arrives before the deadline but waits on the voucher lock past it.
        Carbon::setTestNow($deadline->copy()->subSecond());
        DB::listen(function ($query) use ($deadline) {
            if (str_contains($query->sql, 'reward_redemptions') && str_contains(strtolower($query->sql), 'for update')) {
                Carbon::setTestNow($deadline);
            }
        });
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/admin/vouchers/{$json['voucher_code']}/use")->assertStatus(409)
            ->assertJsonPath('code', 'voucher_expired');
        $this->assertNull(RewardRedemption::findOrFail($json['id'])->used_at);
    }

    public function test_synthetic_clock(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', self::TZ));
        $at = Carbon::parse('2026-11-20 10:00', self::TZ);
        $this->assertTrue(VoucherPolicy::withSyntheticTime($at, fn () => VoucherPolicy::now())->eq($at));
        $this->assertTrue(VoucherPolicy::now()->eq(now()));

        try {
            VoucherPolicy::withSyntheticTime($at, function () { throw new \LogicException('boom'); });
            $this->fail('Unexpected errors must surface.');
        } catch (\LogicException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertTrue(VoucherPolicy::now()->eq(now()), 'The synthetic clock is restored after an error.');

        // Nested scopes restore the outer time.
        VoucherPolicy::withSyntheticTime($at, function () use ($at) {
            VoucherPolicy::withSyntheticTime($at->copy()->addHour(), fn () => null);
            $this->assertTrue(VoucherPolicy::now()->eq($at));
        });

        $times = VoucherPolicy::issueTimes($at);
        $this->assertSame('2026-11-20 02:00:00', $times['issued_at']->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $times['expires_at']->getTimezone()->getName());
        $this->assertSame('2026-12-04 02:00:00', $times['expires_at']->format('Y-m-d H:i:s'));

        // A redemption inside a synthetic scope is issued at the synthetic time, never via HTTP input.
        $user = $this->user();
        $item = RewardItem::create(['name' => 'Tea', 'points_cost' => 100, 'is_active' => true]);
        Sanctum::actingAs($user, ['*']);
        $this->postJson("/api/user/reward-items/{$item->id}/redeem", ['synthetic_time' => '2020-01-01T00:00:00Z'])
            ->assertOk()->assertJsonPath('redemption.expires_at', '2026-12-24T04:00:00Z');
    }
}
