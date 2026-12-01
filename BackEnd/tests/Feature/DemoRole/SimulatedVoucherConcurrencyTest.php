<?php

namespace Tests\Feature\DemoRole;

use App\Http\Controllers\RewardController;
use App\Models\AppSetting;
use App\Models\RewardItem;
use App\Models\User;
use App\Services\CashOut\CashOutService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class SimulatedVoucherConcurrencyTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    protected function beforeRefreshingDatabase(): void
    {
        // Runs before migrate:fresh: never refresh a database outside rvm_db_test_*.
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    public function test_concurrent_voucher_and_cash_out_cannot_overspend_demo(): void
    {
        Http::preventStrayRequests();
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => ['enabled' => true, 'allow_user_ids' => []]]);
        AppSetting::updateOrCreate(['key' => 'cash_out'], ['version' => 1, 'value' => [
            'points_per_unit' => 100, 'rm_per_unit' => 1, 'min_points' => 500,
            'daily_max_sen' => 1000, 'payout_method' => 'manual', 'confirmed' => true]]);
        $item = RewardItem::create(['name' => 'Coffee', 'points_cost' => 500, 'stock' => 2, 'is_active' => true]);

        foreach (['cashout', 'voucher'] as $winner) {
            $owner = User::create(['name' => 'Racing owner', 'email' => Str::uuid() . '@test.local',
                'role' => 'user', 'is_verified' => 1, 'total_points' => 7000]);
            $owner->forceFill(['account_role' => 'demo', 'demo_total_points' => 500])->save();
            $input = ['operation_id' => (string) Str::uuid(), 'settings_version' => 1, 'points' => 500,
                'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789', 'save' => false];
            $request = Request::create('/api/user/reward-items/' . $item->id . '/redeem', 'POST');
            $request->setUserResolver(fn () => $owner);
            $voucher = fn () => app(RewardController::class)->redeem($request, $item->id);
            $cashout = fn () => app(CashOutService::class)->create($owner, $input);

            // A committed peer spends after our snapshot but before our locking read.
            $this->afterStaleSnapshot(function ($peer) use ($winner, $voucher, $cashout) {
                $original = DB::getDefaultConnection();
                DB::setDefaultConnection($peer->getName());
                try {
                    if ($winner === 'voucher') $this->assertSame(200, $voucher()->getStatusCode());
                    else $cashout();
                } finally {
                    DB::setDefaultConnection($original);
                }
            }, function () use ($winner, $voucher, $cashout) {
                if ($winner === 'cashout') {
                    $response = $voucher();
                    $this->assertSame(422, $response->getStatusCode());
                    $this->assertSame('insufficient_demo_points', $response->getData(true)['code']);
                } else {
                    $this->assertSame('insufficient_points', $this->cashOutError($cashout));
                }
            });
            $this->assertSame(0, $owner->fresh()->demo_total_points);
            $this->assertSame(7000, (int) $owner->fresh()->total_points);
            $this->assertDatabaseHas('demo_points_history', ['user_id' => $owner->id, 'points_change' => -500]);
            $this->assertSame(1, DB::table('demo_points_history')->where('user_id', $owner->id)->count());
            $this->assertSame(1, DB::table('reward_redemptions')->where('user_id', $owner->id)->count());
        }
        $this->assertDatabaseCount('points_history', 0);
        $this->assertEquals(2, $item->fresh()->stock);
    }
}
