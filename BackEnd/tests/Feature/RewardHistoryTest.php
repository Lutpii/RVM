<?php
// BackEnd/tests/Feature/RewardHistoryTest.php
namespace Tests\Feature;

use App\Models\RewardItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Feature\CashOut\MakesRedemptions;

class RewardHistoryTest extends TestCase
{
    use RefreshDatabase, MakesRedemptions;

    public function test_history_returns_only_the_authenticated_users_own_redemptions(): void
    {
        $me = User::create([
            'name' => 'Me', 'email' => 'me@test.local', 'phone' => '0111111111',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 0,
        ]);
        $someoneElse = User::create([
            'name' => 'Someone Else', 'email' => 'else@test.local', 'phone' => '0222222222',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 0,
        ]);
        $item = RewardItem::create(['name' => 'Item', 'points_cost' => 10, 'is_active' => true]);

        $this->realRedemption(['user_id' => $me->id, 'reward_item_id' => $item->id, 'reward_name' => 'Item', 'points_spent' => 10]);
        $this->realRedemption(['user_id' => $someoneElse->id, 'reward_item_id' => $item->id, 'reward_name' => 'Item', 'points_spent' => 10]);

        Sanctum::actingAs($me, ['*']);
        $res = $this->getJson('/api/user/reward-redemptions')->assertOk();

        $rows = $res->json('redemptions.data');
        $this->assertCount(1, $rows);
        $this->assertEquals($me->id, $rows[0]['user_id']);
    }

    public function test_history_filter_order_bounds(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-10 12:00:00', 'Asia/Kuala_Lumpur'));
        try {
            $me = User::create(['name' => 'History', 'email' => 'history@example.test', 'role' => 'user', 'is_verified' => 1]);
            Sanctum::actingAs($me, ['*']);
            $make = function (string $date, ?string $used = null, ?string $expiry = null) use ($me) {
                $row = $this->realRedemption(['user_id' => $me->id, 'reward_name' => 'Voucher', 'points_spent' => 10,
                    'voucher_code' => 'RVM-'.\Illuminate\Support\Str::random(12), 'used_at' => $used]);
                \Illuminate\Support\Facades\DB::table('reward_redemptions')->where('id', $row->id)->update([
                    'created_at' => $date, 'expires_at' => $expiry,
                ]);
                return $row->fresh();
            };
            $usedIds = [];
            for ($i = 0; $i < 21; $i++) $usedIds[] = $make('2026-12-10 10:00:00', '2026-12-10 11:00:00')->id;
            $legacy = $make('2026-12-03 00:00:00');
            $active = $make('2026-12-03 23:59:59', null, '2026-12-11 00:00:00');
            $expired = $make('2026-12-03 12:00:00', null, '2026-12-10 04:00:00'); // exact deadline now
            $make('2026-12-02 23:59:59', '2026-12-04 00:00:00');
            $make('2026-12-04 00:00:00', '2026-12-04 00:00:00');
            $this->assertSame('2026-12-03 00:00:00', $legacy->created_at->format('Y-m-d H:i:s'));
            $this->getJson('/api/user/reward-redemptions')->assertOk()
                ->assertJsonPath('redemptions.data.0.id', $active->id)->assertJsonPath('redemptions.data.1.id', $legacy->id)
                ->assertJsonPath('redemptions.per_page', 20);
            $this->getJson('/api/user/reward-redemptions?from=2026-12-03&to=2026-12-03')->assertOk()
                ->assertJsonPath('redemptions.total', 3)->assertJsonPath('redemptions.data.0.id', $active->id)
                ->assertJsonPath('redemptions.data.1.id', $legacy->id)->assertJsonPath('redemptions.data.2.id', $expired->id);
            $this->getJson('/api/user/reward-redemptions?status=expired&from=2026-12-03&to=2026-12-03')->assertOk()
                ->assertJsonPath('redemptions.total', 1)->assertJsonPath('redemptions.data.0.id', $expired->id);
            $this->getJson('/api/user/reward-redemptions?status=used&page=2')->assertOk()->assertJsonPath('redemptions.total', 23)->assertJsonCount(3, 'redemptions.data');
            $this->getJson('/api/user/reward-redemptions?status=used')->assertOk()->assertJsonPath('redemptions.data.0.id', $usedIds[20]);
            $this->getJson('/api/user/reward-redemptions?from=&to=')->assertOk()->assertJsonPath('redemptions.total', 26);
            $this->getJson('/api/user/reward-redemptions?from=2026-12-03')->assertOk()->assertJsonPath('redemptions.total', 25);
            $this->getJson('/api/user/reward-redemptions?to=2026-12-03')->assertOk()->assertJsonPath('redemptions.total', 4);
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-11 00:00:00', 'UTC'));
            $this->getJson('/api/user/reward-redemptions')->assertOk()->assertJsonPath('redemptions.data.0.id', $legacy->id)
                ->assertJsonPath('redemptions.data.1.id', $usedIds[20]);
            $me->forceFill(['account_role' => 'demo'])->save();
            \App\Models\AppSetting::updateOrCreate(['key' => 'demo_role'], ['version' => 1, 'value' => ['enabled' => true, 'allow_user_ids' => []]]);
            Sanctum::actingAs($me->fresh(), ['*']);
            $demo = $make('2026-12-03 00:00:00');
            $demo->forceFill(['is_demo' => true, 'voucher_code' => 'DEMO-11A'])->save();
            $this->getJson('/api/user/reward-redemptions?from=2026-12-03&to=2026-12-03&status=simulated')->assertOk()
                ->assertJsonPath('redemptions.total', 1)->assertJsonPath('redemptions.data.0.id', $demo->id)
                ->assertJsonPath('redemptions.data.0.status', 'simulated')->assertJsonPath('redemptions.data.0.expires_at', null);
            $this->assertSame(['2026-12-03 00:00:00', '2026-12-04 00:00:00'], \App\Support\HistoryDateBounds::forMytDates('2026-12-03', '2026-12-03', 'legacy_myt'));
            $this->assertSame(['2026-12-02 16:00:00', '2026-12-03 16:00:00'], \App\Support\HistoryDateBounds::forMytDates('2026-12-03', '2026-12-03', 'utc'));
            foreach (['from=2026-02-30', 'from=2026-1-03', 'from=2026-12-04&to=2026-12-03', 'status=unknown', 'from[]=2026-12-03'] as $q) {
                $this->getJson('/api/user/reward-redemptions?'.$q)->assertUnprocessable();
            }
        } finally { \Carbon\Carbon::setTestNow(); }
    }
}
