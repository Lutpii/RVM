<?php
namespace Tests\Feature;

use App\Models\{User, RvmMachine, CompactorBatch, DemoPointsHistory, PointsHistory};
use App\Services\{PlatformSimulation, PlatformCreditService};
use App\Support\DemoRoleFlag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Cache, Http};
use Tests\TestCase;

class PlatformIsolationTest extends TestCase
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
        Cache::flush();
        config(['platform.enabled' => true]);
        DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
    }

    private function owner(bool $demo = true): User
    {
        $user = User::create(['name' => 'Booth', 'email' => 'booth@test.local', 'role' => 'user', 'total_points' => 99]);
        $user->forceFill(['account_role' => $demo ? 'demo' : 'user'])->save();
        config(['platform.booth_email' => $user->email]);
        RvmMachine::create(['machine_code' => 'CMP-TEST', 'name' => 'Demo compactor', 'machine_type' => 'compactor', 'status' => 'active', 'is_demo' => true]);
        return $user;
    }

    public function test_replayed_window_survives_cache_loss(): void
    {
        $owner = $this->owner();
        $now = now()->utc()->startOfDay();
        Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
        $simulation = app(PlatformSimulation::class);
        $simulation->tick($now);
        $count = CompactorBatch::count();
        $balance = $owner->fresh()->demo_total_points;
        $this->assertGreaterThan(0, $count);
        // Replayed window models two ticks admitted for the same interval; DB identities survive cache loss.
        Cache::flush();
        Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
        $simulation->tick($now);
        $this->assertSame($count, CompactorBatch::count());
        $this->assertSame($count, DB::table('demo_source_keys')->where('source_key', 'like', 'platform-batch:CMP-TEST:%')->count());
        $this->assertSame($count, DemoPointsHistory::count());
        $this->assertGreaterThan(0, $balance);
        $this->assertSame($balance, $owner->fresh()->demo_total_points);
        $this->assertSame(99, $owner->fresh()->total_points);
        $key = DB::table('demo_source_keys')->where('entity_type', 'compactor_batches')->first()->source_key;
        $this->assertMatchesRegularExpression('/^platform-batch:CMP-TEST:\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $key);
    }

    public function test_next_day_slots_are_new_keys(): void
    {
        $this->owner();
        $now = now()->utc()->startOfDay();
        Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
        app(PlatformSimulation::class)->tick($now);
        $count = DB::table('demo_source_keys')->count();
        app(PlatformSimulation::class)->tick($now->copy()->addDay());
        $this->assertGreaterThan($count, DB::table('demo_source_keys')->count());
    }

    public function test_booth_must_be_demo_or_is_skipped(): void
    {
        $this->owner(false);
        $now = now()->startOfDay();
        Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
        $result = app(PlatformSimulation::class)->tick($now);
        $this->assertSame(1, $result['booth_skipped']);
        $this->assertDatabaseCount('compactor_batches', 0);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_tick_paused_when_flag_off(): void
    {
        $this->owner();
        $now = now()->startOfDay();
        Cache::put(PlatformSimulation::LAST_TICK, $now->copy()->subDay()->toIso8601String());
        DemoRoleFlag::set(['enabled' => false], null, 'test');
        app(PlatformSimulation::class)->tick($now);
        $this->assertDatabaseCount('compactor_batches', 0);
        DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => false], null, 'test');
        app(PlatformSimulation::class)->tick($now);
        $this->assertDatabaseCount('compactor_batches', 0);
    }

    public function test_purge_rows_never_touches_real_balance(): void
    {
        $owner = $this->owner(false);
        $history = PointsHistory::create(['user_id' => $owner->id, 'type' => 'earned', 'points_change' => 99, 'balance_after' => 99, 'source' => 'compactor']);
        app(PlatformSimulation::class)->purgeRows();
        $this->assertSame(99, $owner->fresh()->total_points);
        $this->assertNotNull($history->fresh());
    }
    public function test_generator_and_tick_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['platform_booth_skipped', 'demo_generator_failed'] as $key) {
                $this->assertNotSame('messages.'.$key, trans('messages.'.$key, [], $locale));
            }
        }
    }

}
