<?php
namespace Tests\Feature;

use App\Models\{User, RvmMachine, CompactorBatch, DemoPointsHistory};
use App\Services\{PlatformCreditService, PlatformSimulation, SettingsStore};
use App\Support\DemoRoleFlag;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB, Cache, Http};
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class PlatformConcurrencyTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    private function fixture(): array
    {
        Http::preventStrayRequests();
        Cache::flush();
        config(['platform.enabled' => true]);
        DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
        $user = User::create(['name' => 'Demo booth', 'email' => 'booth@test.local', 'role' => 'user', 'total_points' => 80]);
        $user->forceFill(['account_role' => 'demo'])->save();
        config(['platform.booth_email' => $user->email]);
        $machine = RvmMachine::create(['machine_code' => 'RACE-CMP', 'name' => 'Compactor', 'location_name' => 'Race test', 'machine_type' => 'compactor', 'is_demo' => true, 'status' => 'active']);
        return [$user, $machine];
    }

    public function test_concurrent_ticks_create_each_slot_once(): void
    {
        [$user] = $this->fixture();
        $now = now()->startOfDay();
        $simulation = app(PlatformSimulation::class);
        $counts = $this->afterStaleSnapshot(function ($peer) use ($simulation, $now) {
            $original = DB::getDefaultConnection();
            DB::setDefaultConnection($peer->getName());
            try {
                Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
                $result = $simulation->tick($now);
                $this->assertGreaterThan(0, $result['compactor_batches']);
            } finally {
                DB::setDefaultConnection($original);
            }
        }, function () use ($simulation, $now) {
            Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
            return $simulation->tick($now);
        });
        $this->assertSame(0, $counts['compactor_batches']);
        $this->assertGreaterThan(0, CompactorBatch::count());
        $this->assertSame(CompactorBatch::count(), DemoPointsHistory::count());
        $this->assertSame((int) DemoPointsHistory::sum('points_change'), $user->fresh()->demo_total_points);
        $this->assertSame(80, $user->fresh()->total_points);
    }

    public function test_credit_rechecks_role_and_flag_after_a_stale_snapshot(): void
    {
        [$user, $machine] = $this->fixture();
        foreach (['role', 'flag', 'ticks', 'machine'] as $change) {
            $this->afterStaleSnapshot(function ($peer) use ($change, $user, $machine) {
                if ($change === 'role') $peer->table('users')->where('id', $user->id)->update(['account_role' => 'user']);
                elseif ($change === 'machine') $peer->table('rvm_machines')->where('id', $machine->id)->update(['is_demo' => false]);
                else $peer->table('app_settings')->where('key', 'demo_role')->update(['value' => json_encode(['enabled' => $change === 'ticks', 'ticks_enabled' => false])]);
            }, function () use ($user, $machine) {
                $this->assertNull(app(PlatformCreditService::class)->creditCompactorBatch($user, $machine, 1, 1, 0));
            });
            DB::table('users')->where('id', $user->id)->update(['account_role' => 'demo']);
            DB::table('rvm_machines')->where('id', $machine->id)->update(['is_demo' => true]);
            DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
        }
        $this->assertDatabaseCount('compactor_batches', 0);
        $this->assertDatabaseCount('demo_points_history', 0);
        $this->assertSame(80, $user->fresh()->total_points);
    }
}
