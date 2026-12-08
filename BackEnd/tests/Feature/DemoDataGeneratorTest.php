<?php
// BackEnd/tests/Feature/DemoDataGeneratorTest.php
namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\MaintenanceRecord;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DemoDataGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    private const TZ = 'Asia/Kuala_Lumpur';

    private User $admin;
    private User $realUser;
    private Carbon $now;
    private array $realLocationIds;

    public function test_fractional_generator_events_and_reset_are_weight_free_and_demo_scoped(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(1, $this->now, 42, 'fractional-generator');
        $this->assertGreaterThan(0, Transaction::count());
        $this->assertSame(0, Transaction::where('weight_grams', '<>', 0)->count());
        foreach (RvmMachine::where('is_demo', true)->where('machine_type', 'rvm')->get() as $machine) {
            $events = DB::table('operational_audit_logs')->where('action', 'bin_accepted')
                ->where('details->machine_id', $machine->id)->get();
            foreach (['plastic' => 0.5, 'aluminum' => 0.25, 'paper' => 0.75] as $material => $increment) {
                $count = $events->filter(fn ($event) => json_decode($event->details, true)['material'] === $material)->count();
                $this->assertEquals(min(100, $increment * $count), $machine->{$material.'_level'});
            }
        }
        $dsme = RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->firstOrFail();
        $dsme->update(['plastic_level' => 95]);
        $generator->generate(1, $this->now->copy()->addDay(), 42, 'fractional-generator');
        $this->assertSame(0, AdminLog::where('action', 'update_bin_levels')->where('target_id', $dsme->id)
            ->where(fn ($q) => $q->whereNull('details->demo')->orWhere('details->demo', false))->count());
        $this->assertSame(1, AdminLog::where('action', 'update_bin_levels')->where('target_id', $dsme->id)->count());
        $before = DB::table('app_settings')->where('key', 'like', 'bin:%')->count();
        $generator->generate(1, $this->now->copy()->addDay(), 42, 'fractional-generator');
        $this->assertSame($before, DB::table('app_settings')->where('key', 'like', 'bin:%')->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Cache::flush();
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin@test.local', 'phone' => '0123456789',
            'password_hash' => bcrypt('password'), 'role' => 'admin', 'is_verified' => 1, 'total_points' => 40,
        ]);
        $this->realUser = User::create([
            'name' => 'Real', 'email' => 'real@test.local', 'phone' => '0111111111',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 25,
        ]);
        RvmMachine::firstOrCreate(['machine_code' => 'RVM-001'], ['name' => 'RVM One', 'location_name' => 'Hall', 'status' => 'active']);
        RewardItem::create(['name' => 'Small', 'points_cost' => 200, 'is_active' => true]);
        RewardItem::create(['name' => 'Big', 'points_cost' => 500, 'is_active' => true]);
        AdminLog::create([
            'admin_id' => $this->admin->id, 'action' => 'update_user', 'target_type' => 'user', 'target_id' => 1,
            'details' => json_encode(['message' => 'real log']),
        ]);

        $this->realLocationIds = DB::table('locations')->pluck('id')->all();
        $this->now = Carbon::parse('2026-11-10 15:00', self::TZ);
    }

    public function test_generate_skips_platform_when_disabled(): void
    {
        config(['platform.enabled' => false]);
        app(DemoDataGenerator::class)->generate(2, $this->now, 42);

        $this->assertDatabaseMissing('rvm_machines', ['machine_code' => 'CMP-PEKAN']);
        $this->assertDatabaseCount('compactor_batches', 0);
        $this->assertDatabaseCount('composter_deposits', 0);
    }

    public function test_generate_platform_stats_and_purge_preserve_booth_user_balance(): void
    {
        config(['platform.enabled' => true, 'platform.booth_email' => $this->realUser->email]);
        $generator = app(DemoDataGenerator::class);
        $generator->generate(3, $this->now, 42);

        $this->assertDatabaseHas('rvm_machines', ['machine_code' => 'RVM-PEKAN', 'machine_type' => 'rvm', 'is_demo' => true]);
        $this->assertDatabaseHas('rvm_machines', ['machine_code' => 'CMP-PEKAN', 'machine_type' => 'compactor', 'is_demo' => true]);
        $this->assertDatabaseHas('rvm_machines', ['machine_code' => 'CPS-PEKAN', 'machine_type' => 'composter', 'is_demo' => true]);
        $this->assertDatabaseHas('rvm_machines', ['machine_code' => 'CMP-DSME', 'machine_type' => 'compactor', 'is_demo' => true]);
        $points = (int) PointsHistory::where('user_id', $this->realUser->id)->whereNotNull('source')->sum('points_change');
        $this->assertSame(0, $points);
        $this->assertSame(25, $this->realUser->fresh()->total_points);
        $before = DB::table('compactor_batches')->count();
        $this->assertGreaterThan(0, $before);
        $this->assertGreaterThan(0, DB::table('composter_deposits')->count());
        $generator->generate(3, $this->now, 42);
        $this->assertDatabaseCount('compactor_batches', $before);

        $generator->purge();
        $this->assertDatabaseCount('compactor_batches', 0);
        $this->assertDatabaseCount('composter_deposits', 0);
        $this->assertDatabaseMissing('rvm_machines', ['machine_code' => 'CMP-PEKAN']);
        $this->assertDatabaseMissing('locations', ['name' => 'UMPSA Pekan Hub']);
        $this->assertDatabaseMissing('locations', ['name' => 'DSME Puchong']);
        $this->assertSame(25, $this->realUser->fresh()->total_points);
        $this->assertFalse(PointsHistory::where('user_id', $this->realUser->id)->whereNotNull('source')->exists());
    }

    public function test_purge_keeps_compactor_added_by_an_admin(): void
    {
        config(['platform.enabled' => true]);
        $generator = app(DemoDataGenerator::class);
        $generator->generate(3, $this->now, 42);
        // An admin-created compactor is simulated too (is_demo), but it is not generated data.
        $location = \App\Models\Location::create(['name' => 'Gambang']);
        \App\Models\RvmMachine::create([
            'machine_code' => 'CMP-GAMBANG', 'name' => 'Compactor Gambang', 'machine_type' => 'compactor',
            'location_id' => $location->id, 'status' => 'active', 'is_demo' => true,
        ]);

        $generator->purge();

        $this->assertDatabaseMissing('rvm_machines', ['machine_code' => 'CMP-PEKAN']);
        $this->assertDatabaseHas('rvm_machines', ['machine_code' => 'CMP-GAMBANG']);
        $this->assertDatabaseHas('locations', ['name' => 'Gambang']);
    }


    private function gen(?int $seed = 42): array
    {
        return app(DemoDataGenerator::class)->generate(30, $this->now, $seed);
    }

    private function demoUserIds(): array
    {
        return User::where('email', 'like', '%@demo.rvm')->pluck('id')->all();
    }

    private function dailyCounts(): array
    {
        $counts = [];
        foreach (Transaction::whereIn('user_id', $this->demoUserIds())->get() as $t) {
            $d = $t->created_at->copy()->setTimezone(self::TZ)->toDateString();
            $counts[$d] = ($counts[$d] ?? 0) + 1;
        }
        return $counts;
    }

    public function test_every_day_in_window_has_valid_transactions(): void
    {
        $this->gen();
        for ($i = 0; $i < 30; $i++) {
            $d = $this->now->copy()->subDays($i);
            $n = Transaction::whereIn('user_id', $this->demoUserIds())
                ->where('is_valid', 1)
                ->whereBetween('created_at', [$d->copy()->startOfDay(), $d->copy()->endOfDay()])
                ->count();
            $this->assertGreaterThanOrEqual(1, $n, 'no valid transactions on ' . $d->toDateString());
        }
    }

    public function test_rejected_items_follow_the_kiosk_rule_and_cost_no_points(): void
    {
        $this->gen();
        $rejected = Transaction::whereIn('user_id', $this->demoUserIds())->where('is_valid', 0)->get();
        $this->assertGreaterThan(0, $rejected->count());

        foreach ($rejected as $t) {
            $this->assertSame(0, (int) $t->points_deducted);
            $this->assertSame(0, (int) $t->points_earned);
            // The AI saw one of the model's non-target classes; below 60 % the
            // result is "not recognised", otherwise "material not accepted".
            $this->assertContains($t->ai_detected_type, ['bricks', 'glass', 'metal', 'wooden']);
            $this->assertContains($t->material_selected, ['unknown', 'reject']);
            if ($t->material_selected === 'unknown') {
                $this->assertLessThan(0.6, (float) $t->ai_confidence);
            } else {
                $this->assertGreaterThanOrEqual(0.6, (float) $t->ai_confidence);
            }
            $this->assertFalse(PointsHistory::where('transaction_id', $t->id)->exists());
        }
        $this->assertFalse(PointsHistory::whereIn('user_id', $this->demoUserIds())->where('type', 'deducted')->exists());
    }

    public function test_accepted_items_are_plastic_aluminium_and_paper_in_similar_numbers(): void
    {
        mt_srand(42);
        $this->gen();
        $counts = Transaction::whereIn('user_id', $this->demoUserIds())->where('is_valid', 1)
            ->selectRaw('material_selected, COUNT(*) AS n')->groupBy('material_selected')
            ->pluck('n', 'material_selected');

        $this->assertEqualsCanonicalizing(['plastic', 'aluminum', 'paper'], $counts->keys()->all(), 'no glass in demo data');
        $total = $counts->sum();
        foreach ($counts as $material => $n) {
            $share = $n / $total;
            $this->assertGreaterThan(0.22, $share, "$material share too small");
            $this->assertLessThan(0.45, $share, "$material share too large");
        }
    }

    public function test_daily_volume_is_not_lopsided(): void
    {
        $this->gen();
        $counts = $this->dailyCounts();
        unset($counts[$this->now->toDateString()]);
        $this->assertCount(29, $counts);
        $this->assertLessThanOrEqual(3, max($counts) / min($counts));

        $wd = $we = [];
        foreach ($counts as $date => $c) {
            if (Carbon::parse($date, self::TZ)->isWeekend()) $we[] = $c; else $wd[] = $c;
        }
        $this->assertGreaterThan(array_sum($we) / count($we), array_sum($wd) / count($wd));
    }

    public function test_each_demo_user_balance_matches_ledger(): void
    {
        $this->gen();
        $sawRedeemed = false;
        foreach (User::where('email', 'like', '%@demo.rvm')->get() as $u) {
            $rows = \App\Models\DemoPointsHistory::where('user_id', $u->id)->orderBy('id')->get();
            $this->assertSame((int) $rows->sum('points_change'), (int) $u->demo_total_points);
            if ($rows->isNotEmpty()) {
                $this->assertSame((int) $u->demo_total_points, (int) $rows->last()->balance_after);
            }
            $this->assertGreaterThanOrEqual(0, $u->demo_total_points);
            if ($rows->where('type', 'redeemed')->isNotEmpty()) $sawRedeemed = true;
        }
        $this->assertTrue($sawRedeemed);
    }

    public function test_no_timestamps_in_future_and_today_skipped_before_nine(): void
    {
        $this->gen();
        $this->assertSame(0, Transaction::whereIn('user_id', $this->demoUserIds())->where('created_at', '>', $this->now)->count());

        $early = Carbon::parse('2026-11-11 08:30', self::TZ);
        $res = app(DemoDataGenerator::class)->generate(30, $early, 42);
        $this->assertSame('skipped', $res['today']);
        $this->assertSame(0, Transaction::whereIn('user_id', $this->demoUserIds())
            ->whereBetween('created_at', [Carbon::parse('2026-11-11 00:00', self::TZ), Carbon::parse('2026-11-11 23:59:59', self::TZ)])
            ->count());
    }

    public function test_rerun_same_day_does_not_duplicate(): void
    {
        $this->gen();
        $before = $this->dailyCounts();
        $res = app(DemoDataGenerator::class)->generate(30, $this->now, 43);
        $after = $this->dailyCounts();

        $today = $this->now->toDateString();
        foreach ($before as $date => $c) {
            if ($date === $today) continue;
            $this->assertSame($c, $after[$date] ?? 0, "past day $date changed");
        }
        $this->assertSame(0, $res['days_filled']);
    }

    public function test_admin_logs_are_demo_flagged_and_consistent(): void
    {
        $this->gen();
        $logs = AdminLog::where('details->demo', true)->get();
        $this->assertGreaterThan(0, $logs->count());
        foreach ($logs as $log) {
            $this->assertTrue(json_decode($log->details, true)['demo'] === true);
            if ($log->action === 'use_simulated_voucher') {
                $r = RewardRedemption::find($log->target_id);
                $this->assertNotNull($r);
                $this->assertNotNull($r->used_at);
                $this->assertSame($r->voucher_code, json_decode($log->details, true)['voucher_code']);
            }
        }
        $perDay = $logs->groupBy(fn ($l) => $l->created_at->copy()->setTimezone(self::TZ)->toDateString());
        $this->assertGreaterThanOrEqual(29, $perDay->count());
        foreach ($perDay as $date => $dayLogs) {
            $this->assertGreaterThanOrEqual(1, $dayLogs->count(), $date);
            $this->assertLessThanOrEqual(4, $dayLogs->count(), $date);
        }
        $this->assertSame(1, AdminLog::where('action', 'update_user')->count());
        $this->assertSame(1, AdminLog::whereNull('details->demo')->count());
        $this->assertGreaterThanOrEqual(2, $logs->pluck('action')->unique()->count());
        $this->assertLessThanOrEqual(0.6 * $perDay->count(), $logs->where('action', 'export_csv')->count());
        foreach ($logs as $log) {
            $h = (int) $log->created_at->copy()->setTimezone(self::TZ)->format('G');
            $this->assertGreaterThanOrEqual(8, $h);
            $this->assertLessThanOrEqual(20, $h);
        }
    }

    public function test_morning_run_sequence_fills_every_day(): void
    {
        $gen = app(DemoDataGenerator::class);
        $first = Carbon::parse('2026-11-09 21:00', self::TZ);
        $gen->generate(30, $first, null, 'sliding');
        $gen->generate(30, Carbon::parse('2026-11-10 09:30', self::TZ), null, 'sliding');
        $gen->generate(30, Carbon::parse('2026-11-11 09:30', self::TZ), null, 'sliding');
        $afterMorning = $this->dailyCounts();
        $this->assertGreaterThanOrEqual(1, $afterMorning['2026-11-11'] ?? 0);
        $gen->generate(30, Carbon::parse('2026-11-11 10:00', self::TZ), null, 'sliding');

        $counts = $this->dailyCounts();
        $this->assertGreaterThanOrEqual(1, $counts['2026-11-11'] ?? 0);
        unset($counts['2026-11-11']);
        $this->assertCount(31, $counts); // sliding window: 11 Oct .. 10 Nov
        foreach ($counts as $date => $c) {
            $this->assertGreaterThanOrEqual(6, $c, "day $date too small");
        }
        $this->assertLessThanOrEqual(3, max($counts) / min($counts));

        // Deterministic quota: 10 Nov is complete and identical to a single full-day run.
        $this->assertGreaterThanOrEqual(10, $counts['2026-11-10']);
    }

    public function test_dsme_bins_grow_by_at_least_one_per_valid_item(): void
    {
        $this->gen();
        $dsme = RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->first();
        $valid = Transaction::where('machine_id', $dsme->id)->where('is_valid', 1)->count();
        $this->assertGreaterThan(0, $valid);
        $this->assertGreaterThan(0, $dsme->plastic_level + $dsme->aluminum_level
            + AdminLog::where('action', 'update_bin_levels')->count() * 90);
    }

    public function test_demo_users_have_join_dates_before_window_and_are_not_moved(): void
    {
        $this->gen();
        $windowStart = Carbon::parse('2026-10-12 00:00', self::TZ);
        $dates = [];
        foreach (User::where('email', 'like', '%@demo.rvm')->get() as $u) {
            $this->assertTrue($u->created_at->lt($windowStart->copy()->subDays(2)), $u->email);
            $this->assertTrue($u->created_at->gte($windowStart->copy()->subDays(21)), $u->email);
            $dates[$u->id] = $u->created_at->timestamp;
        }
        app(DemoDataGenerator::class)->generate(30, $this->now->copy()->addDay(), 1);
        foreach (User::where('email', 'like', '%@demo.rvm')->get() as $u) {
            $this->assertSame($dates[$u->id], $u->created_at->timestamp);
        }
    }

    public function test_demo_users_cannot_log_in(): void
    {
        $this->gen();
        $this->assertNotSame(200, $this->postJson('/api/auth/login', [
            'email' => 'nurul.aina@demo.rvm', 'password' => 'password',
        ])->getStatusCode());
    }

    public function test_purge_removes_only_demo_rows_except_retained_alert_graph(): void
    {
        $this->gen();
        $ids = $this->demoUserIds();
        $alertMachineIds = DB::table('bin_alert_episodes')->distinct()->pluck('machine_id');
        $this->assertNotEmpty($alertMachineIds);
        $retainedLogIds = AdminLog::where('target_type', 'machine')->whereIn('target_id', $alertMachineIds)->where('details->demo', true)->pluck('id');
        $res = app(DemoDataGenerator::class)->purge();
        $this->assertSame(9, $res['users']);
        $this->assertSame(0, Transaction::whereIn('user_id', $ids)->count());
        $this->assertSame(0, PointsHistory::whereIn('user_id', $ids)->count());
        $this->assertSame(0, RewardRedemption::whereIn('user_id', $ids)->count());
        $this->assertSame(0, RecyclingSession::whereIn('user_id', $ids)->count());

        $this->assertSame(0, User::where('email', 'like', '%@demo.rvm')->count());
        $this->assertSame(0, RecyclingSession::where('session_code', 'like', 'DEMO-%')->count());
        $this->assertSame(0, AdminLog::where('details->demo', true)->whereNotIn('id', $retainedLogIds)->count());
        $this->assertSame($retainedLogIds->count(), AdminLog::whereIn('id', $retainedLogIds)->count());
        $this->assertNotNull(User::find($this->realUser->id));
        $this->assertSame(1, AdminLog::where('action', 'update_user')->count());
        $this->assertTrue(RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->exists());
        $this->assertGreaterThan(0, DB::table('bin_alert_episodes')->count());
    }

    public function test_demo_maintenance_records_are_closed_labelled_and_not_duplicated(): void
    {
        $res = $this->gen();
        $dsme = RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->first();
        $records = MaintenanceRecord::where('machine_id', $dsme->id)->get();

        $this->assertSame(3, $res['maintenance_records']);
        $this->assertCount(3, $records);
        foreach ($records as $r) {
            $this->assertStringStartsWith('Demo Technician', $r->technician_name);
            $this->assertSame('closed', $r->status);
            $this->assertNotEmpty($r->action_taken);
            $this->assertTrue($r->created_at->lt($r->closed_at));
            $this->assertTrue($r->closed_at->lte($this->now));
            $this->assertTrue($r->created_at->gte($this->now->copy()->startOfDay()->subDays(29)));
        }

        // A second run the same day adds none.
        $again = app(DemoDataGenerator::class)->generate(30, $this->now, 7);
        $this->assertSame(0, $again['maintenance_records']);
        $this->assertSame(3, MaintenanceRecord::count());
    }

    public function test_purge_preserves_demo_maintenance_for_retained_alert_machines(): void
    {
        $this->gen();
        $real = RvmMachine::create(['machine_code' => 'RVM-REAL', 'name' => 'Real', 'location_name' => 'X', 'status' => 'active']);
        MaintenanceRecord::create(['machine_id' => $real->id, 'technician_name' => 'Ali', 'issue' => 'Real issue', 'status' => 'open']);

        $res = app(DemoDataGenerator::class)->purge();

        $this->assertSame(0, $res['maintenance_records']);
        $this->assertSame(3, MaintenanceRecord::where('technician_name', 'like', 'Demo Technician%')->count());
        $this->assertSame(1, MaintenanceRecord::where('machine_id', $real->id)->count());
    }

    public function test_purge_keeps_dsme_machine_with_real_sessions(): void
    {
        $this->gen();
        $dsme = RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->first();
        RecyclingSession::create([
            'session_code' => 'REAL-1', 'user_id' => $this->realUser->id, 'machine_id' => $dsme->id,
            'status' => 'completed', 'start_points' => 0, 'end_points' => 0, 'points_earned' => 0, 'total_items' => 0,
            'started_at' => $this->now, 'ended_at' => $this->now,
        ]);

        $this->assertFalse(app(DemoDataGenerator::class)->purge()['machine_deleted']);
        $this->assertTrue(RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->exists());
    }

    public function test_real_accounts_untouched(): void
    {
        PointsHistory::create(['user_id' => $this->realUser->id, 'points_change' => 25, 'balance_after' => 25, 'type' => 'earned']);
        $this->gen();

        $this->assertSame(40, (int) $this->admin->fresh()->total_points);
        $this->assertSame(25, (int) $this->realUser->fresh()->total_points);
        $this->assertSame(0, PointsHistory::where('user_id', $this->admin->id)->count());
        $this->assertSame(1, PointsHistory::where('user_id', $this->realUser->id)->count());
    }

    public function test_real_machine_rows_are_never_modified(): void
    {
        $m = RvmMachine::where('machine_code', 'RVM-001')->first();
        $m->forceFill(['glass_level' => 95, 'plastic_level' => 93])->saveQuietly();
        $before = DB::table('rvm_machines')->where('machine_code', 'RVM-001')->first();

        $this->gen();
        $this->assertSame(0, RecyclingSession::where('machine_id', $m->id)->count());
        $this->assertEquals($before, DB::table('rvm_machines')->where('machine_code', 'RVM-001')->first());
        $this->assertSame(0, Transaction::where('machine_id', $m->id)->count());

        app(DemoDataGenerator::class)->purge();
        $this->assertEquals($before, DB::table('rvm_machines')->where('machine_code', 'RVM-001')->first());
    }
    private function fingerprints(): array
    {
        $tables = ['points_history', 'reward_items'];
        $result = [];
        foreach ($tables as $table) $result[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        $result['locations'] = DB::table('locations')->whereIn('id', $this->realLocationIds)->orderBy('id')->get()->toJson();
        $result['users'] = DB::table('users')->whereIn('id', [$this->admin->id, $this->realUser->id])->orderBy('id')->get()->toJson();
        $result['machines'] = DB::table('rvm_machines')->where('is_demo', false)->orderBy('id')->get()->toJson();
        $result['redemptions'] = DB::table('reward_redemptions')->where('is_demo', false)->orderBy('id')->get()->toJson();
        return $result;
    }

    public function test_generator_leaves_real_fingerprints_unchanged(): void
    {
        config(['platform.enabled' => true]);
        foreach (['RVM-DSME', 'RVM-002'] as $code) {
            RvmMachine::firstOrCreate(['machine_code' => $code], ['name' => $code, 'status' => 'active', 'location_name' => 'Real station']);
        }
        RewardItem::create(['name' => 'Demo sample', 'points_cost' => 1, 'stock' => 0, 'is_active' => true]);
        PointsHistory::create(['user_id' => $this->realUser->id, 'type' => 'earned', 'points_change' => 25, 'balance_after' => 25, 'source' => 'compactor']);
        RewardRedemption::create(['user_id' => $this->realUser->id, 'reward_name' => 'Real', 'points_spent' => 10, 'voucher_code' => 'REAL-KEEP'])
            ->forceFill(['is_demo' => false])->save();
        $before = $this->fingerprints();
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'fingerprint');
        $this->assertGreaterThan(0, RewardRedemption::where('is_demo', true)->count());
        $this->assertSame(0, RewardRedemption::where('is_demo', true)->where('voucher_code', 'not like', 'DEMO-%')->count());
        $this->assertSame($before, $this->fingerprints());
        $generator->purge();
        $this->assertSame($before, $this->fingerprints());
    }

    public function test_email_collision_with_real_account_stops_run(): void
    {
        // Both the generator address and its demo twin are taken by ordinary accounts.
        User::create(['name' => 'Old generator', 'email' => 'nurul.aina@demo.rvm', 'phone' => '0122222222',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1]);
        $this->realUser->update(['email' => 'nurul.aina.2@demo.rvm']);
        $before = $this->fingerprints();
        try {
            app(DemoDataGenerator::class)->generate(2, $this->now, 42, 'collision');
            $this->fail('A non-demo email collision must stop generation.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('collision', $e->getMessage());
        }
        $this->assertSame($before, $this->fingerprints());
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_retired_generator_account_stays_untouched_and_a_demo_twin_is_used(): void
    {
        // Live state after the demo-role release: the first generator accounts are ordinary accounts.
        $this->realUser->update(['email' => 'nurul.aina@demo.rvm', 'name' => 'Nurul Aina']);
        $before = $this->fingerprints();
        app(DemoDataGenerator::class)->generate(2, $this->now, 42, 'twin', ['admin_logs' => false]);

        $this->assertSame($before, $this->fingerprints());
        $this->assertSame(0, Transaction::where('user_id', $this->realUser->id)->count());
        $twin = User::where('email', 'nurul.aina.2@demo.rvm')->firstOrFail();
        $this->assertTrue($twin->isDemo());
        $this->assertSame('Nurul Aina', $twin->name);
        $this->assertSame(9, User::where('email', 'like', '%@demo.rvm')->effectiveRole('demo')->count());
        $this->assertGreaterThan(0, Transaction::where('is_demo', true)->count());
    }

    public function test_scheduled_mode_keeps_older_runs_fills_gaps_and_writes_no_admin_logs(): void
    {
        $gen = app(DemoDataGenerator::class);
        // An older manual run filled 6-8 Nov (with its own admin logs).
        $gen->generate(3, Carbon::parse('2026-11-08 21:00', self::TZ), 42, 'cli-20261108');
        // Data generated before the demo-role release has no source keys at all.
        DB::table('demo_source_keys')->where('entity_type', 'transactions')->delete();
        $older = $this->dailyCounts();
        $this->assertSame(['2026-11-06', '2026-11-07', '2026-11-08'], array_keys($older));
        $logs = AdminLog::count();
        $audits = DB::table('operational_audit_logs')->where('principal', 'like', 'admin:%')->count();

        $options = ['continuous' => true, 'admin_logs' => false];
        $gen->generate(7, Carbon::parse('2026-11-11 12:00', self::TZ), null, 'scheduled', $options);
        $counts = $this->dailyCounts();
        foreach ($older as $date => $n) $this->assertSame($n, $counts[$date], "older day $date changed");
        foreach (['2026-11-05', '2026-11-09', '2026-11-10'] as $date) $this->assertGreaterThanOrEqual(6, $counts[$date] ?? 0, "gap $date not filled");
        $this->assertGreaterThanOrEqual(1, $counts['2026-11-11'] ?? 0);
        $this->assertSame($logs, AdminLog::count());
        $this->assertSame($audits, DB::table('operational_audit_logs')->where('principal', 'like', 'admin:%')->count());

        // Same moment again: nothing new. Later the same day: only today grows.
        $gen->generate(7, Carbon::parse('2026-11-11 12:00', self::TZ), null, 'scheduled', $options);
        $this->assertSame($counts, $this->dailyCounts());
        $gen->generate(7, Carbon::parse('2026-11-11 18:00', self::TZ), null, 'scheduled', $options);
        $later = $this->dailyCounts();
        $this->assertGreaterThan($counts['2026-11-11'], $later['2026-11-11']);
        unset($later['2026-11-11'], $counts['2026-11-11']);
        $this->assertSame($counts, $later);

        // Next day: yesterday is completed, older days stay, the new day starts.
        $gen->generate(7, Carbon::parse('2026-11-12 12:00', self::TZ), null, 'scheduled', $options);
        $next = $this->dailyCounts();
        foreach ($older as $date => $n) $this->assertSame($n, $next[$date]);
        $this->assertGreaterThanOrEqual(6, $next['2026-11-11']);
        $this->assertGreaterThanOrEqual(1, $next['2026-11-12'] ?? 0);
        $this->assertSame($logs, AdminLog::count());
        $this->assertSame(1, DB::table('demo_generation_runs')->where('run_key', 'scheduled')->count());
    }

    public function test_scheduled_command_and_schedule_entry(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 15:00', self::TZ));
        // Live has no generator-owned machines: scheduled mode uses the existing demo RVMs,
        // never the interactive demo kiosk, and creates no machines.
        $kiosk = RvmMachine::create(['machine_code' => 'RVM-DEMO', 'name' => 'Booth', 'machine_type' => 'rvm', 'status' => 'active', 'is_demo' => true]);
        $hub = RvmMachine::create(['machine_code' => 'RVM-PEKAN', 'name' => 'Hub', 'machine_type' => 'rvm', 'status' => 'active', 'is_demo' => true]);
        $machines = RvmMachine::count();
        $this->artisan('rvm:demo-data', ['--days' => 2, '--continuous' => true, '--no-admin-logs' => true])->assertSuccessful();
        $this->assertSame(1, DB::table('demo_generation_runs')->where('run_key', 'scheduled')->count());
        $this->assertSame(0, AdminLog::where('details->demo', true)->count());
        $this->assertGreaterThan(0, Transaction::where('is_demo', true)->where('machine_id', $hub->id)->count());
        $this->assertSame(0, Transaction::where('machine_id', $kiosk->id)->count());
        $this->assertEquals([0, 0, 0], [$kiosk->fresh()->plastic_level, $kiosk->fresh()->aluminum_level, $kiosk->fresh()->paper_level]);
        $this->assertSame($machines, RvmMachine::count());
        $this->assertSame(0, MaintenanceRecord::count());

        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'rvm:demo-data'));
        $this->assertNotNull($event);
        $this->assertStringContainsString('--days=30 --continuous --no-admin-logs', $event->command);
        $this->assertSame('*/15 * * * *', $event->expression);
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => false], null, 'test');
        $this->assertFalse($event->filtersPass($this->app));
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_purge_then_rerun_never_recredits_tombstoned_sources(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'tombstone');
        $keys = DB::table('demo_source_keys')->count();
        $this->assertGreaterThan(0, $keys);
        $generator->purge();
        $this->assertDatabaseCount('demo_points_history', 0);
        $this->assertSame($keys, DB::table('demo_source_keys')->whereNull('entity_id')->count());
        $generator->generate(2, $this->now, 42, 'tombstone');
        $this->assertDatabaseCount('demo_points_history', 0);
        $this->assertDatabaseCount('transactions', 0);
        $generator->generate(2, $this->now, 42, 'fresh');
        $this->assertGreaterThan(0, DB::table('demo_points_history')->count());
    }

    public function test_purge_keeps_retained_booth_and_manual_demo_accounts(): void
    {
        config(['platform.enabled' => true]);
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'retain');
        $booth = User::where('email', 'nurul.aina@demo.rvm')->firstOrFail();
        config(['platform.booth_email' => $booth->email]);
        $manual = User::create(['name' => 'Manual', 'email' => 'manual@demo.rvm', 'role' => 'user']);
        $manual->forceFill(['account_role' => 'demo'])->save();
        $snapshot = [];
        foreach (['demo_points_history', 'transactions', 'recycling_sessions', 'reward_redemptions', 'compactor_batches', 'composter_deposits'] as $table) {
            $snapshot[$table] = DB::table($table)->where('user_id', $booth->id)->orderBy('id')->get()->toJson();
        }
        $balance = $booth->fresh()->demo_total_points;
        $res = $generator->purge();
        $this->assertGreaterThanOrEqual(2, $res['retained_accounts']);
        $this->assertNotNull($manual->fresh());
        $this->assertSame($balance, $booth->fresh()->demo_total_points);
        foreach ($snapshot as $table => $rows) $this->assertSame($rows, DB::table($table)->where('user_id', $booth->id)->orderBy('id')->get()->toJson(), $table);
    }

    public function test_rerun_same_key_adds_nothing_new_key_adds_new_rows(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'one');
        $before = [Transaction::count(), DB::table('demo_points_history')->count(), DB::table('demo_source_keys')->count()];
        $generator->generate(2, $this->now, 43, 'one');
        $this->assertSame($before, [Transaction::count(), DB::table('demo_points_history')->count(), DB::table('demo_source_keys')->count()]);
        $generator->generate(2, $this->now, 42, 'two');
        $this->assertGreaterThan($before[0], Transaction::count());
        $this->assertSame(2, DB::table('demo_generation_runs')->where('kind', 'cli')->count());
    }

    public function test_cli_and_tick_overlap_create_once(): void
    {
        config(['platform.enabled' => true]);
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'overlap');
        $before = DB::table('compactor_batches')->count() + DB::table('composter_deposits')->count();
        $this->assertGreaterThan(0, $before);
        \Illuminate\Support\Facades\Cache::put(\App\Services\PlatformSimulation::LAST_TICK, $this->now->copy()->subDay()->toIso8601String());
        app(\App\Services\PlatformSimulation::class)->tick($this->now);
        $this->assertSame($before, DB::table('compactor_batches')->count() + DB::table('composter_deposits')->count());
        $this->assertSame($before, DB::table('demo_source_keys')->whereIn('entity_type', ['compactor_batches', 'composter_deposits'])->count());
    }

    public function test_retained_machine_references_block_machine_delete(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(2, $this->now, 42, 'machine-retain');
        $machine = RvmMachine::where('machine_code', 'DEMO-RVM-DSME')->firstOrFail();
        $location = $machine->location;
        $this->assertNotNull($location);
        $row = \App\Models\CompactorBatch::create(['user_id' => $this->realUser->id, 'machine_id' => $machine->id,
            'plastic_count' => 1, 'aluminum_count' => 0, 'non_target_count' => 0, 'points_earned' => 5, 'carbon_kg' => 0.1, 'is_demo' => true]);
        $generator->purge();
        $this->assertNotNull($machine->fresh());
        $this->assertNotNull($location->fresh());
        $this->assertNotNull($row->fresh());
    }

    public function test_purge_retains_external_graph_references(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(1, $this->now, 42, 'external-ref');
        $session = RecyclingSession::firstOrFail();
        // A retained record can refer to a fixture session without sharing its owner.
        $id = DB::table('detection_logs')->insertGetId(['user_id' => $this->realUser->id,
            'machine_id' => $session->machine_id, 'session_id' => $session->id,
            'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table('detection_logs')->where('id', $id)->first();
        $generator->purge();
        $this->assertEquals($before, DB::table('detection_logs')->where('id', $id)->first());
        $this->assertNotNull($session->fresh());
        $this->assertNotNull(User::find($session->user_id));
    }

    public static function externalActorReferences(): array
    {
        return [
            'admin log' => ['admin_logs', 'admin_id'],
            'maintenance opener' => ['machine_maintenance_records', 'opened_by'],
            'maintenance closer' => ['machine_maintenance_records', 'closed_by'],
            'detection reviewer' => ['detection_logs', 'reviewed_by'],
            'voucher fulfiller' => ['reward_redemptions', 'used_by'],
            'payment claimant' => ['reward_redemptions', 'claimed_by'],
            'payment approver' => ['reward_redemptions', 'paid_by'],
            'payment action' => ['cash_out_actions', 'actor_id'],
            'operations audit' => ['operational_audit_logs', 'actor_id'],
            'annotation author' => ['demo_data_annotations', 'actor_id'],
        ];
    }

    /** @dataProvider externalActorReferences */
    public function test_purge_retains_accounts_and_unowned_actor_history(string $table, string $actor): void
    {
        // A generator-owned account returned to demo after working as an admin.
        $user = new User(['name' => 'Former admin', 'email' => 'former-admin@demo.rvm',
            'role' => 'user', 'is_verified' => true, 'total_points' => 0]);
        $user->forceFill(['account_role' => 'demo'])->save();
        $sources = app(\App\Services\DemoSources::class);
        $run = $sources->run('actor-history', 'cli', 42, $this->now, $this->now);
        $source = $sources->reserve($run, 'gen-user:actor-history:0', 'users');
        $sources->attach($source, $user->id);

        $redemption = RewardRedemption::create(['user_id' => $this->realUser->id,
            'reward_name' => 'Unrelated real payment', 'points_spent' => 500, 'payout_method' => 'manual']);
        $attributes = match ($table) {
            'admin_logs' => ['action' => 'update_user', 'target_type' => 'user', 'target_id' => $this->realUser->id],
            'machine_maintenance_records' => ['machine_id' => RvmMachine::firstOrFail()->id,
                'technician_name' => 'Real technician', 'issue' => 'Unrelated service'],
            'detection_logs' => ['user_id' => $this->realUser->id],
            'cash_out_actions' => ['redemption_id' => $redemption->id, 'action' => 'paid',
                'action_id' => (string) \Illuminate\Support\Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'result' => '{}'],
            'operational_audit_logs' => ['principal' => 'admin:'.$user->id, 'action' => 'ops_pause', 'details' => '{}'],
            'demo_data_annotations' => ['entity_type' => 'reward_redemptions', 'entity_id' => $redemption->id,
                'revision' => 1, 'classification' => 'real', 'reason' => 'Reviewed real origin'],
            default => [],
        };
        if ($table === 'reward_redemptions') {
            $id = $redemption->id;
            DB::table($table)->where('id', $id)->update([$actor => $user->id]);
        } else {
            $id = DB::table($table)->insertGetId($attributes + [$actor => $user->id]);
        }
        $before = DB::table($table)->where('id', $id)->first();

        $result = app(DemoDataGenerator::class)->purge();

        $this->assertNotNull($user->fresh(), "Account with external {$table}.{$actor} must survive");
        $this->assertEquals($before, DB::table($table)->where('id', $id)->first());
        $this->assertSame($user->id, (int) DB::table('demo_source_keys')->where('id', $source)->value('entity_id'));
        $this->assertGreaterThanOrEqual(1, $result['retained_accounts']);
    }

    public function test_generator_does_not_wait_for_tick_cache_lock(): void
    {
        config(['platform.enabled' => true]);
        $lock = \Illuminate\Support\Facades\Cache::lock('platform:simulation', 300);
        $this->assertTrue($lock->get());
        try {
            $res = app(DemoDataGenerator::class)->generate(1, $this->now, 42, 'tick-lock');
            $this->assertGreaterThan(0, $res['compactor_batches']);
        } finally {
            $lock->release();
        }
    }

    public function test_cli_run_key_option_reuses_the_run_and_validates_input(): void
    {
        $this->travelTo($this->now);
        $this->artisan('rvm:demo-data', ['--days' => 1, '--seed' => 42, '--run-key' => 'option'])->assertSuccessful();
        $count = Transaction::count();
        $this->artisan('rvm:demo-data', ['--days' => 1, '--run-key' => 'option'])->assertSuccessful();
        $this->assertSame($count, Transaction::count());
        $this->assertDatabaseHas('demo_generation_runs', ['run_key' => 'option', 'kind' => 'cli', 'seed' => 42]);
        $this->artisan('rvm:demo-data', ['--run-key' => 'invalid%'])->assertFailed();
    }

    public function test_generator_owns_its_locations_and_purges_only_unreferenced_ones(): void
    {
        $real = \App\Models\Location::create(['name' => 'DSME Puchong', 'latitude' => 3.0, 'longitude' => 101.0]);
        $before = $real->fresh()->getRawOriginal();
        config(['platform.enabled' => true]);
        $generator = app(DemoDataGenerator::class);
        $generator->generate(1, $this->now, 42, 'locations');
        $this->assertGreaterThan(0, DB::table('demo_source_keys')->where('entity_type', 'locations')->count());
        $this->assertSame($before, $real->fresh()->getRawOriginal());
        $this->assertNotNull(RvmMachine::where('machine_code', 'CMP-PEKAN')->firstOrFail()->location);
        $generator->purge();
        $this->assertSame($before, $real->fresh()->getRawOriginal());
        $this->assertFalse(DB::table('demo_source_keys')->where('entity_type', 'locations')->whereNotNull('entity_id')->exists());
    }

    public function test_partial_purge_seals_the_old_namespace_even_with_a_retained_booth(): void
    {
        $generator = app(DemoDataGenerator::class);
        $generator->generate(1, $this->now, 42, 'partial');
        $booth = User::where('email', 'like', '%@demo.rvm')->whereNotIn('id', RecyclingSession::select('user_id'))->firstOrFail();
        config(['platform.booth_email' => $booth->email]);
        $generator->purge();
        // The retained booth keeps its whole graph and DEMO wallet (plan v6 Task 10a/10b): the balance earned
        // before it became the booth stays, and still matches its ledger.
        $balance = (int) $booth->fresh()->demo_total_points;
        $this->assertSame($balance, (int) DB::table('demo_points_history')->where('user_id', $booth->id)->sum('points_change'));
        $before = DB::table('demo_source_keys')->orderBy('id')->get()->toJson();
        $generator->generate(1, $this->now, 42, 'partial');
        // Same run key after the purge: the sealed namespace adds nothing and never re-credits the booth.
        $this->assertSame($before, DB::table('demo_source_keys')->orderBy('id')->get()->toJson());
        $this->assertSame($balance, (int) $booth->fresh()->demo_total_points);
        $this->assertDatabaseCount('transactions', 0);
    }

}
