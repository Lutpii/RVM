<?php

namespace Tests\Feature;

use App\Models\PointsHistory;
use App\Models\RvmMachine;
use App\Models\User;
use App\Services\CompactorSettingsService;
use App\Services\PlatformCreditService;
use App\Services\RewardConfigService;
use App\Services\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class PlatformCreditTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', \Illuminate\Support\Facades\DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
    }

    public function test_compactor_batch_seeds_ultra_rvm_reward_config_per_item(): void
    {
        app(\App\Services\RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 8, 'glass' => 5, 'paper' => 3]);
        $user = $this->user();
        $machine = $this->machine('compactor');
        $at = now()->subDay()->startOfSecond();

        $batch = app(PlatformCreditService::class)->creditCompactorBatch($user, $machine, 6, 4, 3, $at);

        // Initial Compactor amounts snapshot the current Ultra RVM rewards.
        $this->assertSame(62, $batch->points_earned);
        $this->assertSame(100, $user->fresh()->total_points);
        $this->assertSame('0.976', $batch->carbon_kg);
        $this->assertTrue($batch->is_demo);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertTrue($batch->created_at->equalTo($at));
        $this->assertSame(62, $user->fresh()->demo_total_points);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_compactor_batch_uses_compactor_points_not_ultra_rvm(): void
    {
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 8]);
        app(CompactorSettingsService::class)->save([
            'plastic' => 3, 'aluminum' => 3, 'points_plastic' => 2, 'points_aluminum' => 11,
        ]);
        $user = $this->user();
        $machine = $this->machine('compactor');
        $service = app(PlatformCreditService::class);
        $this->assertSame(6, $service->creditCompactorBatch($user, $machine, 3, 0, 2)->points_earned);
        app(RewardConfigService::class)->save(['plastic' => 30, 'aluminum' => 40]);
        $this->assertSame(28, $service->creditCompactorBatch($user, $machine, 3, 2, 5, now()->addMinute())->points_earned);
        $this->assertSame(100, $user->fresh()->total_points);
    }

    public function test_compactor_zero_points_do_not_use_the_ultra_random_fallback(): void
    {
        app(RewardConfigService::class)->save([]);
        app(CompactorSettingsService::class)->save([
            'plastic' => 3, 'aluminum' => 3, 'points_plastic' => 0, 'points_aluminum' => 0,
        ]);
        $batch = app(PlatformCreditService::class)->creditCompactorBatch($this->user(), $this->machine('compactor'), 3, 2, 7);
        $this->assertSame(0, $batch->points_earned);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_composter_deposit_preserves_stats_and_existing_balance(): void
    {
        Storage::fake('local');
        app(PlatformSettingsService::class)->save([
            'composter_points_per_kg' => 10,
            'composter_kg_co2_per_kg' => 0.44,
        ]);
        $user = $this->user();
        $machine = $this->machine('composter');

        $user->fresh()->increment('total_points', 10);
        $deposit = app(PlatformCreditService::class)->creditComposterDeposit($user, $machine, 2.5);

        $this->assertSame(25, $deposit->points_earned);
        $this->assertSame('1.100', $deposit->carbon_kg);
        $this->assertTrue($deposit->is_demo);
        $this->assertSame(110, $user->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_platform_simulation_adds_no_spendable_points(): void
    {
        $user = $this->user();
        $history = PointsHistory::create(['user_id' => $user->id, 'type' => 'earned',
            'points_change' => 100, 'balance_after' => 100, 'description' => 'Historical simulation']);
        $service = app(PlatformCreditService::class);
        $batch = $service->creditCompactorBatch($user, $this->machine('compactor'), 3, 2, 1);
        $deposit = $service->creditComposterDeposit($user, $this->machine('composter'), 2.5);
        $this->assertTrue($batch->is_demo);
        $this->assertTrue($deposit->is_demo);
        $this->assertGreaterThan(0, $batch->points_earned);
        $this->assertGreaterThan(0, $deposit->points_earned);
        $this->assertSame(100, $user->fresh()->total_points);
        $this->assertSame([$history->id], PointsHistory::pluck('id')->all());
        $this->assertSame(100, $history->fresh()->points_change);
    }

    public function test_wrong_machine_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(PlatformCreditService::class)->creditCompactorBatch($this->user(), $this->machine('composter'), 1, 1, 0);
    }

    private function user(): User
    {
        $user = User::create([
            'name' => 'Credit Test User',
            'email' => 'platform-credit@example.test',
            'role' => 'user',
            'is_verified' => true,
            'total_points' => 100,
        ]);
        $user->forceFill(['account_role' => 'demo'])->save();
        return $user;
    }

    private function machine(string $type): RvmMachine
    {
        return RvmMachine::create([
            'machine_code' => 'CREDIT-' . $type,
            'name' => ucfirst($type),
            'machine_type' => $type,
            'status' => 'active',
            'is_demo' => true,
        ]);
    }
}
