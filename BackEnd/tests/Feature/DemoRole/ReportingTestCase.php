<?php

namespace Tests\Feature\DemoRole;

use App\Models\{User, RvmMachine, RecyclingSession, Transaction, PointsHistory, DemoPointsHistory, RewardRedemption, CompactorBatch, ComposterDeposit};
use App\Support\ReportingScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http, Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class ReportingTestCase extends TestCase
{
    use RefreshDatabase;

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
        Cache::flush();
        config(['platform.enabled' => true]);
    }

    protected function member(string $role = 'user'): User
    {
        $user = User::create(['name' => 'Reporting', 'email' => uniqid().'@test.local',
            'role' => 'user', 'is_verified' => true, 'total_points' => 400])
            ->forceFill(['account_role' => $role, 'demo_total_points' => 75]);
        $user->save();
        return $user;
    }

    protected function activity(?User $user, string $class, string $material = 'plastic'): Transaction
    {
        $user ??= User::guest();
        $machine = RvmMachine::rvmOnly()->where('is_demo', false)->firstOrFail();
        $session = RecyclingSession::create(['session_code' => ($class === 'prefix' ? 'DEMO-' : 'REPORT-').uniqid(),
            'machine_id' => $machine->id, 'user_id' => $user?->id, 'status' => 'completed', 'started_at' => now()]);
        $session->forceFill(['is_demo' => $class === 'demo'])->save();
        $tx = Transaction::create(['machine_id' => $machine->id, 'session_id' => $session->id,
            'user_id' => $user?->id, 'material_selected' => $material, 'is_valid' => true, 'points_earned' => 10]);
        if ($user) PointsHistory::create(['user_id' => $user->id, 'session_id' => $session->id,
            'transaction_id' => $tx->id, 'points_change' => 10, 'balance_after' => 400, 'type' => 'earned']);
        return $tx;
    }

    protected function voucher(User $user, ?bool $demo, string $code): RewardRedemption
    {
        $row = new RewardRedemption;
        $row->forceFill(['user_id' => $user->id, 'reward_name' => 'Coffee', 'points_spent' => 10,
            'voucher_code' => $code, 'is_demo' => $demo])->save();
        return $row;
    }

}
