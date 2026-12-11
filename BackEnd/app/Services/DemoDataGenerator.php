<?php
// BackEnd/app/Services/DemoDataGenerator.php
namespace App\Services;

use App\Models\AdminLog;
use App\Models\DemoPointsHistory;
use App\Support\{DemoRoleFlag, OpsPause};
use Illuminate\Http\Request;
use App\Http\Controllers\RewardController;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates realistic, purgeable demo data (users, sessions, transactions,
 * redemptions, admin logs). Durable run/source identities own the fixture graph.
 * Currency writes use DemoWallet and the shared simulated redemption policy;
 * email suffixes and DEMO codes are labels, never purge authority.
 */
class DemoDataGenerator
{
    private const TZ = 'Asia/Kuala_Lumpur';
    public const EMAIL_SUFFIX = '@demo.rvm';
    private const DAY_START = 8 * 3600;
    private const DAY_END = 20 * 3600;
    private const REJECT_PERCENT = 7;
    private const REDEEM_PERCENT = 15;
    private const DSME_PERCENT = 60;
    // Classes of the deployed model (best_rs.pt) that no machine accepts.
    private const NON_TARGET = ['bricks', 'glass', 'metal', 'wooden'];

    /** Demo machines a real kiosk screen uses; scheduled generation leaves them alone. */
    private const KIOSK_DEMO_CODES = ['RVM-DEMO'];

    // [name, activity weight 1-5]
    private const USERS = [
        ['Nurul Aina', 5], ['Muhammad Haziq', 4], ['Tan Wei Jie', 3], ['Siti Nur Aisyah', 3],
        ['Priya Devi', 2], ['Lim Mei Ling', 2], ['Ahmad Danial', 1], ['Rajesh Kumar', 1], ['Farah Hanis', 1],
    ];

    /** @var array<string, array> */
    private array $users = [];
    /** @var array{dsme: RvmMachine, others: RvmMachine[]} */
    private array $machines;
    private array $rewardItems = [];
    private ?User $admin = null;
    private array $rates;
    private ?Carbon $windowStart = null;
    /** Scheduled mode: days already filled by any earlier run count as filled, never refilled. */
    private bool $continuous = false;
    private bool $adminLogs = true;

    public function __construct(private RewardConfigService $rewards, private PlatformSimulation $platform)
    {
    }

    public static function isDemoEmail(string $email): bool
    {
        return str_ends_with($email, self::EMAIL_SUFFIX);
    }

    private string $runKey;
    private int $runId;

    /**
     * $options: admin_logs (bool, default true) writes the simulated admin audit entries;
     * continuous (bool, default false) is the scheduled mode: a fixed run key, no fixed
     * seed, and a day that already holds generated items from any run is left alone.
     */
    public function generate(int $days, CarbonInterface $now, ?int $seed = null, ?string $runKey = null, array $options = []): array
    {
        $this->adminLogs = ($options['admin_logs'] ?? true) === true;
        $this->continuous = ($options['continuous'] ?? false) === true;
        $runKey ??= 'cli-'.Carbon::instance($now)->utc()->format('Ymd');
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $runKey) || $days < 1 || $days > 365) {
            throw new \InvalidArgumentException('Invalid run key or days (1-365).');
        }
        return DB::transaction(function () use ($days, $now, $seed, $runKey) {
            OpsPause::assertOpen();
            // Lock the owner/admin set before settings or source rows, including flag edits.
            User::orderBy('id')->lockForUpdate()->get();
            if (!DemoRoleFlag::enabled()) throw new \RuntimeException('demo_role_disabled');
            $this->runKey = $runKey;
            $from = Carbon::instance($now)->startOfDay()->subDays($days - 1);
            $this->runId = app(DemoSources::class)->run($runKey, 'cli', $seed ?? 0, $from, $now);
            $run = DB::table('demo_generation_runs')->where('id', $this->runId)->lockForUpdate()->first();
            if ($run->kind !== 'cli') throw new \RuntimeException('Run key collision.');
            // Purge seals the namespace. Retained owners never make tombstoned fixture sources live again.
            if (DB::table('demo_source_keys')->where('run_id', $this->runId)->whereNull('entity_id')->lockForUpdate()->first()) {
                return ['days_filled' => 0, 'transactions' => 0, 'admin_logs' => 0, 'today' => 'skipped', 'maintenance_records' => 0];
            }
            $result = $this->generateWindow($days, $now, $this->continuous ? null : (int) $run->seed);
            $this->invalidateCaches();
            return $result;
        }, 3);
    }

    private function generateWindow(int $days, CarbonInterface $now, ?int $seed): array
    {
        if ($seed !== null) mt_srand($seed);

        $now = Carbon::instance($now)->setTimezone(self::TZ);
        $this->rates = $this->rewards->load();

        $result = ['days_filled' => 0, 'transactions' => 0, 'admin_logs' => 0, 'today' => 'skipped'];
        $windowStart = $now->copy()->startOfDay()->subDays($days - 1);
        $this->windowStart = $windowStart;
        $this->prepare();
        if (!$this->users) return $result + ['maintenance_records' => 0, 'retained_accounts' => 0];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $now->copy()->startOfDay()->subDays($i);
            $isToday = $i === 0;
            // Deterministic per-date quota, independent of what already exists.
            $quota = $this->quotaFor($day);
            $existing = $this->existingItems($day);

            if (!$isToday) {
                // Scheduled mode: a day another run already generated stays exactly as it is.
                if ($this->continuous && !$this->dayFilled($day) && $existing > 0) continue;
                if ($this->dayFilled($day)) {
                    // Complete a day that was first generated as a partial "today".
                    $missing = $quota - $existing;
                    if ($missing > 0) {
                        $from = $this->lastDemoItemTime($day) ?? $day->copy()->addSeconds(self::DAY_START);
                        $until = $day->copy()->addSeconds(self::DAY_END);
                        if ($from->gt($until)) $from = $until->copy();
                        $count = DB::transaction(fn () => $this->generateItems($day, $missing, $from, $until));
                        $result['transactions'] += $count;
                    }
                    continue;
                }
                $n = DB::transaction(function () use ($day, $quota) {
                    $count = $this->generateItems($day, $quota, $day->copy()->addSeconds(self::DAY_START), $day->copy()->addSeconds(self::DAY_END));
                    return [$count, $this->adminLogs ? $this->generateAdminLogs($day, null) : 0];
                });
                $result['transactions'] += $n[0];
                $result['admin_logs'] += $n[1];
                $result['days_filled']++;
                continue;
            }

            // Today: proportional share of the quota, only the missing difference is added.
            $open = $day->copy()->addSeconds(self::DAY_START);
            if ($now->lt($day->copy()->setTime(9, 0))) {
                $result['today'] = 'skipped';
                continue;
            }
            $frac = min(1, max(0, $open->diffInSeconds($now) / (self::DAY_END - self::DAY_START)));
            $target = (int) round($quota * $frac);
            if ($quota > 0) $target = max(1, $target);
            $missing = $target - $existing;
            if ($missing <= 0) {
                $result['today'] = 'skipped';
                continue;
            }
            $hadSessions = $this->dayFilled($day);
            $from = $this->lastDemoItemTime($day) ?? $open;
            $added = DB::transaction(function () use ($day, $missing, $from, $now, $hadSessions) {
                $count = $this->generateItems($day, $missing, $from, $now);
                return [$count, $hadSessions || !$this->adminLogs ? 0 : $this->generateAdminLogs($day, $now)];
            });
            $result['transactions'] += $added[0];
            $result['admin_logs'] += $added[1];
            $result['today'] = $hadSessions ? 'topped_up' : 'filled';
            if (!$hadSessions) $result['days_filled']++;
        }

        $result['maintenance_records'] = $this->continuous ? 0 : $this->generateMaintenanceRecords($windowStart, $now);

        if (config('platform.enabled')) {
            // Scheduled mode fills the Compactor/Composter days the 10-minute tick missed
            // (it only looks back one day), on the existing demo machines, like a tick.
            $result += $this->platform->generate($windowStart, $now, $this->machines['dsme'], $this->continuous ? null : $this->runId);
        }

        return $result;
    }

    public function purge(): array
    {
        return DB::transaction(function () {
            OpsPause::assertOpen();
            // The complete owner set is locked once, in ascending order, before graph checks.
            $users = User::orderBy('id')->lockForUpdate()->get();
            $sources = DB::table('demo_source_keys')->whereNotNull('entity_id')->lockForUpdate()->get();
            $owned = fn ($table) => $sources->where('entity_type', $table)->pluck('entity_id')->map(fn ($id) => (int) $id)->all();
            $removable = [];
            $retained = 0;
            $userTables = ['points_history', 'demo_points_history', 'recycling_sessions', 'transactions',
                'reward_redemptions', 'compactor_batches', 'composter_deposits', 'user_payout_accounts', 'detection_logs', 'session_items'];
            $actorReferences = [
                'bin_alert_episodes' => ['acknowledged_by'],
                'admin_logs' => ['admin_id'],
                'machine_maintenance_records' => ['opened_by', 'closed_by'],
                'detection_logs' => ['reviewed_by'],
                'reward_redemptions' => ['used_by', 'claimed_by', 'paid_by'],
                'cash_out_actions' => ['actor_id'],
                'demo_data_annotations' => ['actor_id'],
            ];
            foreach ($users as $user) {
                if (!$user->isDemo() && !in_array($user->id, $owned('users'), true)) continue;
                $safe = $user->isDemo() && in_array($user->id, $owned('users'), true)
                    && $user->email !== config('platform.booth_email') && (int) $user->total_points === 0;
                foreach ($userTables as $table) {
                    if (DB::table($table)->where('user_id', $user->id)->whereNotIn('id', $owned($table))->exists()) $safe = false;
                }
                // Actor references are independent of row ownership through user_id.
                // Retain the account rather than cascade-delete history or erase its attribution.
                foreach ($actorReferences as $table => $columns) {
                    if (DB::table($table)->whereNotIn('id', $owned($table))->where(function ($q) use ($columns, $user) {
                        foreach ($columns as $column) $q->orWhere($column, $user->id);
                    })->exists()) $safe = false;
                }
                if (DB::table('point_adjustment_operations')->where(function ($q) use ($user) {
                    $q->where('original_actor_id', $user->id)->orWhere('original_user_id', $user->id);
                })->exists() || DB::table('point_notices')->where('original_user_id', $user->id)->exists()) $safe = false;
                // Operational evidence is permanent, including generator-owned rows.
                // Older rows may lack snapshots, so ownership cannot waive actor retention.
                if (DB::table('operational_audit_logs')->where('actor_id', $user->id)->exists()) $safe = false;
                // Any kiosk/login or external item/fulfilment reference makes the whole account retained.
                if (DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->exists()
                    || DB::table('qr_sessions')->where('scanned_by', $user->id)->exists()
                    || DB::table('session_items')->whereIn('session_id', DB::table('recycling_sessions')->where('user_id', $user->id)->select('id'))->exists()
                    || DB::table('cash_out_notifications')->whereIn('redemption_id', DB::table('reward_redemptions')->where('user_id', $user->id)->select('id'))->exists()) $safe = false;
                $sessionIds = DB::table('recycling_sessions')->where('user_id', $user->id)->pluck('id');
                $transactionIds = DB::table('transactions')->where('user_id', $user->id)->pluck('id');
                foreach (['detection_logs', 'transactions', 'points_history', 'session_items'] as $table) {
                    if (DB::table($table)->whereIn('session_id', $sessionIds)->whereNotIn('id', $owned($table))->exists()) $safe = false;
                }
                if (DB::table('points_history')->whereIn('transaction_id', $transactionIds)->exists()) $safe = false;
                if ($safe) $removable[] = $user->id; else $retained++;
            }
            $result = $this->platform->purgeRows($removable);
            foreach (array_reverse($userTables) as $table) {
                $ids = DB::table($table)->whereIn('user_id', $removable)->whereIn('id', $owned($table))->pluck('id');
                DB::table('demo_source_keys')->where('entity_type', $table)->whereIn('entity_id', $ids)->update(['entity_id' => null]);
                DB::table($table)->whereIn('id', $ids)->delete();
            }
            DB::table('demo_source_keys')->where('entity_type', 'users')->whereIn('entity_id', $removable)->update(['entity_id' => null]);
            $result['users'] = User::whereKey($removable)->delete();
            // Retained users' event targets must keep their log and maintenance graph too.
            // Scheduler evaluation has no user/ops lock. Serialize generated-machine
            // deletion on ascending machine rows, then recheck alert proof with current reads.
            $ownedMachineIds = RvmMachine::whereKey($owned('rvm_machines'))->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $retainedMachineIds = [];
            foreach (['bin_alert_states', 'bin_alert_episodes'] as $table) {
                $retainedMachineIds = array_merge($retainedMachineIds, DB::table($table)->whereIn('machine_id',$ownedMachineIds)->orderBy('id')->lockForUpdate()->pluck('machine_id')->all());
            }
            foreach (['recycling_sessions', 'transactions', 'compactor_batches', 'composter_deposits', 'qr_sessions', 'detection_logs', 'session_items', 'bin_alert_states', 'bin_alert_episodes'] as $table) {
                $retainedMachineIds = array_merge($retainedMachineIds, DB::table($table)->whereNotNull('machine_id')->pluck('machine_id')->all());
            }
            $machineIds = RvmMachine::whereKey($owned('rvm_machines'))->where('is_demo', true)
                ->whereNotIn('machine_code', ['RVM-DSME', 'RVM-001', 'RVM-002'])->whereNotIn('id', $retainedMachineIds)->pluck('id')->all();
            // A manual maintenance record also retains its machine.
            $blocked = DB::table('machine_maintenance_records')->whereIn('machine_id', $machineIds)->whereNotIn('id', $owned('machine_maintenance_records'))->pluck('machine_id')->all();
            $machineIds = array_values(array_diff($machineIds, $blocked));
            $maintenance = DB::table('machine_maintenance_records')->whereIn('machine_id', $machineIds)->whereIn('id', $owned('machine_maintenance_records'))->pluck('id');
            DB::table('demo_source_keys')->where('entity_type', 'machine_maintenance_records')->whereIn('entity_id', $maintenance)->update(['entity_id' => null]);
            $result['maintenance_records'] = DB::table('machine_maintenance_records')->whereIn('id', $maintenance)->delete();
            $logs = AdminLog::whereIn('id', $owned('admin_logs'))->get()->filter(function ($log) use ($machineIds, $removable) {
                if ($log->target_type === 'machine') return in_array($log->target_id, $machineIds);
                if ($log->target_type === 'reward_redemption') return !RewardRedemption::whereKey($log->target_id)->exists();
                return $removable !== [] && !User::where('email', config('platform.booth_email'))->exists();
            })->modelKeys();
            DB::table('demo_source_keys')->where('entity_type', 'admin_logs')->whereIn('entity_id', $logs)->update(['entity_id' => null]);
            $result['admin_logs'] = AdminLog::whereKey($logs)->delete();
            DB::table('demo_source_keys')->where('entity_type', 'rvm_machines')->whereIn('entity_id', $machineIds)->update(['entity_id' => null]);
            $result['machine_deleted'] = RvmMachine::whereIn('id', $machineIds)->where('machine_code', 'DEMO-RVM-DSME')->exists();
            $result['platform_machines'] = RvmMachine::whereIn('id', $machineIds)->delete();
            $locationIds = Location::whereKey($owned('locations'))->whereDoesntHave('machines')->pluck('id');
            DB::table('demo_source_keys')->where('entity_type', 'locations')->whereIn('entity_id', $locationIds)->update(['entity_id' => null]);
            $result['platform_locations'] = Location::whereKey($locationIds)->delete();
            $result['retained_accounts'] = $retained;
            $this->invalidateCaches();
            return $result;
        }, 3);
    }

    private function invalidateCaches(): void
    {
        Cache::forget('rvm:public_stats');
        Cache::forget('platform:public_stats');
        \App\Support\LandingShowcase::forgetCaches();
        foreach (['all', 'real', 'demo'] as $scope) {
            Cache::forget("admin:dashboard:stats:{$scope}");
            Cache::forget("admin:dashboard:chart-data:{$scope}");
            Cache::forget("admin:dashboard:stats:{$scope}:v2");
            Cache::forget("admin:dashboard:chart-data:{$scope}:v2");
        }
    }

    // ---- maintenance records (A06) ----------------------------------------

    /** Demo service history is recognisable by this technician-name prefix. */
    private const DEMO_TECHNICIAN = 'Demo Technician';

    /** [days ago opened, hours until closed, technician, issue, action taken] */
    private const MAINTENANCE_DEMO = [
        [24, 3, 'Demo Technician A', 'Plastic flap did not open fully during a deposit.', 'Cleaned the flap guide and re-tested 5 deposits.'],
        [13, 2, 'Demo Technician B', 'Camera image too dark in the early morning.', 'Adjusted the LED strip angle and checked detection on 10 items.'],
        [4, 1, 'Demo Technician A', 'Aluminium bin level read full while half empty.', 'Re-seated the level sensor cable and recalibrated the reading.'],
    ];

    /**
     * A few closed service records on the demo machine, so the Service History
     * panel has something to show. Created once; reruns add nothing.
     */
    private function generateMaintenanceRecords(Carbon $windowStart, Carbon $now): int
    {
        $dsme = $this->machines['dsme'];
        $exists = MaintenanceRecord::where('machine_id', $dsme->id)
            ->where('technician_name', 'like', self::DEMO_TECHNICIAN . '%')->exists();
        if ($exists) return 0;

        $written = 0;
        foreach (self::MAINTENANCE_DEMO as [$daysAgo, $hours, $technician, $issue, $action]) {
            $opened = $now->copy()->startOfDay()->subDays($daysAgo)->setTime(10, 15);
            $closed = $opened->copy()->addHours($hours);
            if ($opened->lt($windowStart) || $closed->gt($now)) continue;

            $record = new MaintenanceRecord([
                'machine_id'      => $dsme->id,
                'technician_name' => $technician,
                'issue'           => $issue,
                'action_taken'    => $action,
                'status'          => 'closed',
                'opened_by'       => $this->admin?->id,
                'closed_by'       => $this->admin?->id,
                'closed_at'       => $closed,
            ]);
            $record->created_at = $opened;
            $record->updated_at = $closed;
            $record->save();
            $this->stamp($record, $opened);
            $written++;
        }
        return $written;
    }

    // ---- setup -----------------------------------------------------------

    private function prepare(): void
    {
        $this->users = [];
        foreach (self::USERS as $i => [$name, $weight]) {
            $email = Str::slug($name, '.') . self::EMAIL_SUFFIX;
            $user = User::where('email', $email)->lockForUpdate()->first();
            if ($user && !$user->isDemo()) {
                // The first generator accounts stayed ordinary accounts after the demo-role
                // release (unused vouchers blocked conversion). Leave them untouched and use a
                // second, demo-role address for the same person.
                $email = Str::slug($name, '.') . '.2' . self::EMAIL_SUFFIX;
                $user = User::where('email', $email)->lockForUpdate()->first();
            }
            if ($user && !$user->isDemo()) throw new \RuntimeException('Email collision with non-demo account: '.$email);
            $key = 'gen-user:'.$this->runKey.':'.$i;
            $previous = DB::table('demo_source_keys')->where('source_key', $key)->lockForUpdate()->first();
            if ($previous && !$previous->entity_id) continue;
            if (!$user) {
                $password = Str::random(64);
                $user = app(AccountRoleService::class)->createSystem($this->runKey, ['name' => $name, 'email' => $email,
                    'password' => $password, 'password_confirmation' => $password]);
                $joined = $this->windowStart->copy()->subDays(3 + crc32($email) % 18)->setTime(10, 0);
                $user->forceFill(['created_at' => $joined, 'updated_at' => $joined])->saveQuietly();
                $source = app(DemoSources::class)->reserve($this->runId, $key, 'users');
                app(DemoSources::class)->attach($source, $user->id);
            }
            if (!$previous && DB::table('demo_source_keys')->where('entity_type', 'users')->where('entity_id', $user->id)->lockForUpdate()->first()) {
                $source = app(DemoSources::class)->reserve($this->runId, $key, 'users');
                if ($source !== null) app(DemoSources::class)->attach($source, $user->id);
            }
            if (DemoRoleFlag::allows($user) && $user->account_status === 'active') $this->users[$email] = ['model' => $user, 'weight' => $weight];
        }
        if (!$this->users) return;
        if ($this->continuous) {
            // Scheduled mode never creates or claims machines: it uses the demo RVMs that
            // exist, except the interactive demo kiosk, whose bins must stay usable.
            $rvms = RvmMachine::rvmOnly()->where('is_demo', true)->where('status', 'active')
                ->whereNotIn('machine_code', self::KIOSK_DEMO_CODES)->orderBy('id')->get()->all();
            if (!$rvms) { $this->users = []; return; }
            // The first takes plastic and aluminium (2-bin); all of them share the paper.
            $this->machines = ['dsme' => $rvms[0], 'others' => $rvms];
            $this->rewardItems = RewardItem::where('is_active', true)->where('points_cost', '>', 0)->orderBy('points_cost')->get()->all();
            $this->admin = User::query()->effectiveRole('admin')->orderBy('id')->first();
            return;
        }
        $dsme = $this->ownedMachine('DEMO-RVM-DSME', 'RVM DSME', 'rvm');
        $others = [$this->ownedMachine('DEMO-RVM-001', 'RVM One', 'rvm'), $this->ownedMachine('DEMO-RVM-002', 'RVM Two', 'rvm')];
        $this->machines = ['dsme' => $dsme, 'others' => $others];
        if (config('platform.enabled')) {
            foreach (['RVM-PEKAN' => 'rvm', 'CMP-PEKAN' => 'compactor', 'CPS-PEKAN' => 'composter', 'CMP-DSME' => 'compactor'] as $code => $type) {
                $this->ownedMachine($code, $code, $type);
            }
        }

        $this->rewardItems = RewardItem::where('is_active', true)
            ->where('points_cost', '>', 0)
            ->orderBy('points_cost')->get()->all();
        $this->admin = User::query()->effectiveRole('admin')->orderBy('id')->first();
    }

    private function ownedMachine(string $code, string $name, string $type): RvmMachine
    {
        $sources = app(DemoSources::class);
        $machine = RvmMachine::where('machine_code', $code)->lockForUpdate()->first();
        if ($machine) {
            if (!$machine->is_demo || !DB::table('demo_source_keys')->where('entity_type', 'rvm_machines')->where('entity_id', $machine->id)->lockForUpdate()->first()) {
                throw new \RuntimeException('Machine collision: '.$code);
            }
            $source = $sources->reserve($this->runId, 'gen-machine:'.$this->runKey.':'.$code, 'rvm_machines');
            if ($source !== null) $sources->attach($source, $machine->id);
            return $machine;
        }
        $source = $sources->reserve($this->runId, 'gen-machine:'.$this->runKey.':'.$code, 'rvm_machines');
        if ($source === null) throw new \RuntimeException('Machine source is tombstoned: '.$code);
        $location = $this->ownedLocation(str_contains($code, 'PEKAN') ? 'UMPSA Pekan Hub' : 'DSME Puchong');
        $machine = RvmMachine::create(['machine_code' => $code, 'name' => $name, 'machine_type' => $type,
            'location_id' => $location->id, 'location_name' => $location->name, 'status' => 'active', 'is_demo' => true]);
        $sources->attach($source, $machine->id);
        return $machine;
    }

    private function ownedLocation(string $station): Location
    {
        // Dedicated names keep a real station with the original name entirely untouched.
        $name = 'DEMO-'.$station;
        $location = Location::where('name', $name)->lockForUpdate()->first();
        if ($location && !DB::table('demo_source_keys')->where('entity_type', 'locations')->where('entity_id', $location->id)->lockForUpdate()->first()) {
            throw new \RuntimeException('Location collision: '.$name);
        }
        $source = app(DemoSources::class)->reserve($this->runId, 'gen-location:'.$this->runKey.':'.Str::slug($station), 'locations');
        if (!$location) {
            if ($source === null) throw new \RuntimeException('Location source is tombstoned: '.$name);
            $location = Location::create(['name' => $name]);
        }
        if ($source !== null) app(DemoSources::class)->attach($source, $location->id);
        return $location;
    }

    // ---- per-day volume --------------------------------------------------

    /** Raw (unclamped) quota: a pure function of the date. */
    private function rawQuota(Carbon $day): int
    {
        $h = crc32($day->toDateString());
        // About 4x the first pilot volume, so the RVM share of CO2 on the landing
        // page sits closer to the Compactor and Composter (18 Nov 2026).
        [$lo, $hi] = $day->isWeekend() ? [24, 44] : [40, 72];
        return $lo + $h % ($hi - $lo + 1);
    }

    /** Deterministic per-date quota, clamped to +-30% of the previous date's raw quota. */
    private function quotaFor(Carbon $day): int
    {
        $quota = $this->rawQuota($day);
        $prev = $this->rawQuota($day->copy()->subDay());
        return max((int) ceil($prev * 0.7), min((int) floor($prev * 1.3), $quota));
    }

    private function dayBounds(Carbon $day): array
    {
        return [$day->copy()->startOfDay(), $day->copy()->endOfDay()];
    }

    /** True when THIS run already generated items on the day. */
    private function dayFilled(Carbon $day): bool
    {
        return DB::table('demo_source_keys')->where('run_id', $this->runId)->where('source_key', 'like', 'gen:'.$this->runKey.':'.$day->format('Ymd').'%')->exists();
    }

    /** Items THIS run generated on the day (also numbers the next item key). */
    private function demoItemCount(Carbon $day): int
    {
        return DB::table('demo_source_keys')->where('run_id', $this->runId)->where('source_key', 'like', 'gen:'.$this->runKey.':'.$day->format('Ymd').'%')->count();
    }

    /**
     * Items already on the day for the fill decision. Scheduled mode counts every item of
     * every generator account (@demo.rvm), including data from before source keys existed.
     */
    private function existingItems(Carbon $day): int
    {
        if (!$this->continuous) return $this->demoItemCount($day);
        return Transaction::whereBetween('created_at', $this->dayBounds($day))
            ->whereIn('user_id', User::where('email', 'like', '%'.self::EMAIL_SUFFIX)->select('id'))->count();
    }

    private function lastDemoItemTime(Carbon $day): ?Carbon
    {
        $max = Transaction::whereBetween('created_at', $this->dayBounds($day))
            ->whereIn('id', DB::table('demo_source_keys')->where('run_id', $this->runId)->where('entity_type', 'transactions')->select('entity_id'))
            ->max('created_at');
        return $max ? Carbon::parse($max, self::TZ)->addSecond() : null;
    }

    // ---- sessions / items ------------------------------------------------

    /** Generates $items items on $day between $from and $until; returns how many were written. */
    private function generateItems(Carbon $day, int $items, Carbon $from, Carbon $until): int
    {
        $span = max(0, $from->diffInSeconds($until) - 60);
        $sessions = [];
        for ($left = $items; $left > 0;) {
            $n = min(mt_rand(1, 4), $left);
            $sessions[] = ['start' => $from->copy()->addSeconds($span > 0 ? mt_rand(0, $span) : 0), 'items' => $n];
            $left -= $n;
        }
        usort($sessions, fn ($a, $b) => $a['start']->timestamp <=> $b['start']->timestamp);

        foreach ($sessions as $s) {
            $this->runSession($s['start'], $s['items'], $until);
        }
        return $items;
    }

    private function pickUser(): User
    {
        $total = array_sum(array_column($this->users, 'weight'));
        $roll = mt_rand(1, $total);
        foreach ($this->users as $u) {
            $roll -= $u['weight'];
            if ($roll <= 0) return $u['model'];
        }
        return end($this->users)['model'];
    }

    private function runSession(Carbon $start, int $items, Carbon $until): void
    {
        $user = User::whereKey($this->pickUser()->id)->lockForUpdate()->firstOrFail();
        if (!$user->isDemo() || !DemoRoleFlag::allows($user)) throw new \RuntimeException('demo_role_disabled');
        $useDsme = !$this->machines['others'] || mt_rand(1, 100) <= self::DSME_PERCENT;
        $machine = $useDsme
            ? $this->machines['dsme']
            : $this->machines['others'][mt_rand(0, count($this->machines['others']) - 1)];
        $machine = $machine->fresh();
        // Accepted materials are plastic, aluminium and paper (no glass), and
        // the demo should show them in roughly equal numbers. The DSME machine
        // only takes plastic and aluminium (2-bin), so the other machines lean
        // on paper: with DSME_PERCENT = 60 this works out to about a third each.
        $weights = $useDsme
            ? ['plastic' => 1, 'aluminum' => 1]
            : ['plastic' => 1, 'aluminum' => 1, 'paper' => 10];

        $session = $this->stamp(RecyclingSession::create([
            'session_code' => 'DEMO-' . strtoupper(Str::random(10)),
            'user_id' => $user->id,
            'machine_id' => $machine->id,
            'status' => 'active',
            'start_points' => 0,
            'end_points' => 0,
            'points_earned' => 0,
            'total_items' => 0,
            'started_at' => $start,
        ]), $start);

        $at = $start->copy();
        $earnedTotal = 0;
        $balance = (int) $user->demo_total_points;
        $ordinal = $this->demoItemCount($start);

        for ($k = 0; $k < $items; $k++) {
            $eventKey = 'gen:'.$this->runKey.':'.$start->format('Ymd').str_pad((string) ($ordinal + $k), 3, '0', STR_PAD_LEFT);
            $source = app(DemoSources::class)->reserve($this->runId, $eventKey, 'transactions');
            if ($source === null) continue;
            if ($at->gt($until)) $at = $until->copy();
            $material = $this->pickWeighted($weights);
            $rejected = mt_rand(1, 100) <= self::REJECT_PERCENT;

            if ($rejected) {
                // Rejected items are the model's non-target classes (bricks,
                // glass, metal, wooden) with a spread of AI confidence. Same
                // rule as the kiosk: below 60 % the AI result is 'unknown',
                // otherwise it is a recognised material this machine does not
                // take ('reject'). The class the AI saw is kept in
                // ai_detected_type. 0 points, no deduction, no history row.
                $nonTarget = self::NON_TARGET[mt_rand(0, count(self::NON_TARGET) - 1)];
                $confidence = mt_rand(3000, 9500) / 10000;
                $tx = $this->stamp(Transaction::create([
                    'session_id' => $session->id, 'user_id' => $user->id, 'machine_id' => $machine->id,
                    'material_selected' => $confidence < 0.6 ? 'unknown' : 'reject',
                    'ai_detected_type' => $nonTarget,
                    'ai_confidence' => $confidence,
                    'is_valid' => 0, 'weight_grams' => 0, 'points_earned' => 0, 'points_deducted' => 0,
                ]), $at);
            } else {
                $points = (int) ($this->rates[$material] ?? 0);
                $tx = $this->stamp(Transaction::create([
                    'session_id' => $session->id, 'user_id' => $user->id, 'machine_id' => $machine->id,
                    'material_selected' => $material, 'ai_detected_type' => $material,
                    'ai_confidence' => mt_rand(8200, 9900) / 10000,
                    'is_valid' => 1, 'weight_grams' => 0, 'points_earned' => 0, 'points_deducted' => 0,
                ]), $at);
                $earnedTotal += $points;
                if ($points > 0) {
                    $entry = app(DemoWallet::class)->credit($user, $points, $eventKey, 'generator_item', $tx->id);
                    $this->stamp($entry, $at);
                    $balance = $entry->balance_after;
                }
                $tx->forceFill(['is_demo' => true, 'demo_points_earned' => $points])->saveQuietly();
                app(BinLevels::class)->addAccepted($machine, $material,
                    app(\App\Support\BinSimulation::class)->incrementFor($material), $eventKey);
            }
            app(DemoSources::class)->attach($source, $tx->id);
            $at = $at->copy()->addSeconds(mt_rand(45, 150));
        }
        $endAt = $at->gt($until) ? $until->copy() : $at->copy();

        if ($machine->isDirty()) $machine->save();
        $session->forceFill([
            'status' => 'completed', 'total_items' => $items, 'points_earned' => 0, 'is_demo' => true, 'credit_currency' => 'demo', 'demo_points_earned' => $earnedTotal,
            'end_points' => 0, 'demo_end_points' => $balance, 'ended_at' => $endAt, 'updated_at' => $endAt,
        ])->saveQuietly();

        $this->maybeRedeem($user, $balance, $endAt, $until);
    }

    /** @param array<string, int> $weights */
    private function pickWeighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $w) {
            $roll -= $w;
            if ($roll <= 0) return $key;
        }
        return array_key_last($weights);
    }

    private function maybeRedeem(User $user, int $balance, Carbon $at, Carbon $until): void
    {
        if (!$this->rewardItems || $balance < $this->rewardItems[0]->points_cost) return;
        if (mt_rand(1, 100) > self::REDEEM_PERCENT) return;

        $affordable = array_values(array_filter($this->rewardItems, fn ($i) => $i->points_cost <= $balance));
        $item = $affordable[mt_rand(0, count($affordable) - 1)];
        $time = $at->copy()->addSeconds(60);
        if ($time->gt($until)) $time = $until->copy();
        if (!$item->isAvailableFor($user)) return;
        $request = Request::create('/internal/generator/redeem', 'POST');
        $request->setUserResolver(fn () => $user);
        // Task 8 owns this branch in RewardController; reuse it, including all eligibility and stock guards.
        // The scoped clock issues the 14-day deadline from the simulated redemption time.
        $response = \App\Support\VoucherPolicy::withSyntheticTime($time,
            fn () => app(RewardController::class)->redeem($request, $item->id));
        if ($response->getStatusCode() !== 200) throw new \RuntimeException('Simulated voucher rejected: '.$response->getContent());
        $data = $response->getData(true);
        $redemption = RewardRedemption::findOrFail($data['redemption']['id']);
        $this->stamp($redemption, $time);
        $entry = DemoPointsHistory::where('event_key', 'voucher:'.$redemption->id)->firstOrFail();
        $this->stamp($entry, $time);
    }

    // ---- admin logs ------------------------------------------------------

    /** $now null = a complete past day. Returns the number of logs written (1-4). */
    private function generateAdminLogs(Carbon $day, ?Carbon $now): int
    {
        if (!$this->admin) return 0;

        $open = $day->copy()->addSeconds(self::DAY_START);
        $close = $now ? $now->copy() : $day->copy()->addSeconds(self::DAY_END);
        $at = fn () => $open->copy()->addSeconds($close->gt($open) ? mt_rand(0, $open->diffInSeconds($close)) : 0);
        $written = 0;
        $target = mt_rand(1, 4);

        // Full DSME bin -> collection request, then the bins are reset (counts as 2 logs).
        // Only the demo machine is ever touched; real machines are never written.
        $m = RvmMachine::whereKey($this->machines['dsme']->id)
            ->where(fn ($q) => $q->where('aluminum_level', '>=', 90)->orWhere('plastic_level', '>=', 90)
                ->orWhere('glass_level', '>=', 90)->orWhere('paper_level', '>=', 90))
            ->first();
        if ($m) {
            $t = $at();
            $this->log('request_bin_collection', 'system', 0, "Collection requested for 1 machine(s)", $t);
            $t = $t->copy()->addMinutes(mt_rand(5, 30));
            if ($t->gt($close)) $t = $close->copy();
            app(BinLevels::class)->set($m, array_fill_keys(BinLevels::FIELDS, 0), User::findOrFail($this->admin->id));
            $this->stamp(AdminLog::where('action', 'update_bin_levels')->where('target_id', $m->id)->latest('id')->firstOrFail(), $t);
            $written += 2;
        }

        // Mark older, still-unused demo vouchers as used.
        $latest = $close->copy()->subDay();
        $vouchers = RewardRedemption::whereIn('user_id', array_map(fn ($u) => $u['model']->id, $this->users))
            ->whereNull('used_at')->whereNotNull('voucher_code')->where('created_at', '<=', $latest)
            ->inRandomOrder(mt_rand())->limit(mt_rand(1, 2))->get();
        foreach ($vouchers as $r) {
            if ($written >= $target) break;
            $t = $at();
            if ($t->lt($r->created_at->copy()->addDay())) $t = $r->created_at->copy()->addDay();
            if ($t->gt($close)) $t = $close->copy();
            // A voucher past its deadline is never used: ordinary expiry is skipped.
            if (\App\Support\VoucherPolicy::isExpired($r, $t)) continue;
            $request = Request::create('/internal/generator/use', 'POST', ['scope' => 'demo']);
            $request->setUserResolver(fn () => $this->admin);
            $response = \App\Support\VoucherPolicy::withSyntheticTime($t,
                fn () => app(\App\Http\Controllers\AdminController::class)->useVoucher($request, $r->voucher_code));
            if ($response->getStatusCode() === 409 && ($response->getData(true)['code'] ?? null) === 'voucher_expired') continue;
            if ($response->getStatusCode() !== 200) throw new \RuntimeException('Simulated voucher use rejected.');
            $r->refresh()->forceFill(['used_at' => $t, 'updated_at' => $t])->saveQuietly();
            $log = AdminLog::where('action', 'use_simulated_voucher')->where('target_id', $r->id)->latest('id')->firstOrFail();
            $details = json_decode($log->details, true);
            $details['demo'] = true;
            $log->forceFill(['details' => json_encode($details, JSON_THROW_ON_ERROR)])->saveQuietly();
            $this->stamp($log, $t);
            $written++;
        }

        // Machine edit entry (message only; the machine row is not changed), at most every few days.
        if ($written < $target && $written < 4 && !$this->recentDemoLog('update_machine', $day, 1)) {
            $this->log('update_machine', 'machine', $this->machines['dsme']->id, 'Updated machine: RVM DSME', $at());
            $written++;
        }

        // Report export with a varied range, on roughly half of the days.
        if ($written === 0 ? mt_rand(1, 100) <= 90 : ($written < 4 && mt_rand(1, 100) <= 10)) {
            $to = $day->toDateString();
            $from = match (mt_rand(0, 2)) {
                0 => $day->copy()->subDays(6)->toDateString(),
                1 => $day->copy()->startOfMonth()->toDateString(),
                default => $to,
            };
            $this->log('export_csv', 'transactions', 0, "Exported formal report ({$from} to {$to})", $at());
            $written++;
        }

        if ($written === 0) {
            $to = $day->toDateString();
            $from = $day->copy()->subDays(6)->toDateString();
            $this->log('export_csv', 'transactions', 0, "Exported formal report ({$from} to {$to})", $at());
            $written++;
        }

        return $written;
    }

    private function recentDemoLog(string $action, Carbon $day, int $days): bool
    {
        return AdminLog::where('details->demo', true)->where('action', $action)
            ->whereBetween('created_at', [$day->copy()->subDays($days)->startOfDay(), $day->copy()->endOfDay()])
            ->exists();
    }

    private function log(string $action, string $targetType, int $targetId, string $message, Carbon $at): void
    {
        $this->stamp(AdminLog::create([
            'admin_id' => $this->admin->id, 'action' => $action, 'target_type' => $targetType, 'target_id' => $targetId,
            'details' => json_encode(['message' => $message, 'demo' => true]),
        ]), $at);
    }

    /** Overwrites created_at/updated_at with the generated time (stored in the app timezone). */
    private function stamp($model, Carbon $at)
    {
        $model->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
        if ($model instanceof Transaction) return $model; // Its gen:{run}:{YYYYMMDDnnn} key is reserved before insert.
        $source = app(DemoSources::class)->reserve($this->runId, 'gen-row:'.$this->runKey.':'.$model->getTable().':'.$model->id, $model->getTable());
        if ($source !== null) app(DemoSources::class)->attach($source, $model->id);
        return $model;
    }
}
