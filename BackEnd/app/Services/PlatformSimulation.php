<?php

namespace App\Services;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\RvmMachine;
use App\Models\User;
use Carbon\Carbon;
use App\Support\DemoRoleFlag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlatformSimulation
{
    private const LOCK = 'platform:simulation';
    public const LAST_TICK = 'platform:last_tick';
    // Generator-owned platform fixture codes; ownership is durable, never inferred from the code.
    public const GENERATED_CODES = ['RVM-PEKAN', 'CMP-PEKAN', 'CPS-PEKAN', 'CMP-DSME'];

    public function __construct(private PlatformCreditService $credits)
    {
    }

    public function generate(Carbon $start, Carbon $end, RvmMachine $dsme, ?int $runId = null): array
    {
        // CLI already holds ops; never acquire a cache lock after that barrier.
        return $this->fill($start, $end, $runId);
    }

    public function tick(Carbon $now): array
    {
        if (!config('platform.enabled') || !DemoRoleFlag::ticksEnabled()) return ['compactor_batches' => 0, 'composter_deposits' => 0, 'booth_skipped' => 0];
        return $this->locked(function () use ($now) {
            $lastTick = Cache::get(self::LAST_TICK);
            $from = $lastTick ? Carbon::parse($lastTick)->setTimezone($now->timezone) : $now->copy()->subMinutes(10);
            if ($from->lt($now->copy()->subDay())) {
                $from = $now->copy()->subDay();
            }
            if ($from->gte($now)) {
                return ['compactor_batches' => 0, 'composter_deposits' => 0, 'booth_skipped' => 0];
            }

            $counts = $this->fill($from, $now);
            Cache::forever(self::LAST_TICK, $now->toIso8601String());
            if (array_sum($counts) > 0) {
                foreach (['stats', 'chart-data'] as $report) Cache::forget("admin:dashboard:{$report}:demo:v2");
            }

            return $counts;
        });
    }

    public function locked(callable $callback): mixed
    {
        return Cache::lock(self::LOCK, 300)->block(10, $callback);
    }

    // Called inside the generator's locked purge transaction.
    public function purgeRows(array $removableUserIds = []): array
    {
        // Only wholly removable fixture owners supplied by the generator may lose events.
        // Retained booth/manual accounts keep their full graph and wallet, including source keys.
        $counts = [];
        foreach (['compactor_batches', 'composter_deposits'] as $table) {
            $ids = DB::table($table)->whereIn('user_id', $removableUserIds)->where('is_demo', true)->pluck('id');
            DB::table('demo_source_keys')->where('entity_type', $table)->whereIn('entity_id', $ids)->update(['entity_id' => null]);
            $counts[$table] = DB::table($table)->whereIn('id', $ids)->delete();
        }
        return $counts + ['platform_machines' => 0, 'platform_locations' => 0];
    }

    private function fill(Carbon $from, Carbon $through, ?int $runId = null): array
    {
        $email = config('platform.booth_email');
        $booth = $email ? User::where('email', $email)->effectiveRole('demo')->where('account_status', 'active')->first() : null;
        $users = User::where('email', 'like', '%' . DemoDataGenerator::EMAIL_SUFFIX)->effectiveRole('demo')->where('account_status', 'active')->orderBy('id')
            ->when($booth, fn ($query) => $query->whereKeyNot($booth->id))->get()->values();
        $counts = ['compactor_batches' => 0, 'composter_deposits' => 0, 'booth_skipped' => (int) (!$booth)];
        if (!$booth && $users->isEmpty()) {
            return $counts;
        }

        $machines = RvmMachine::whereIn('machine_type', ['compactor', 'composter'])
            ->where('is_demo', true)->where('status', 'active')
            ->when($runId, fn ($q) => $q->whereIn('id', DB::table('demo_source_keys')->where('entity_type', 'rvm_machines')->whereNotNull('entity_id')->select('entity_id')))
            ->orderBy('id')->get();
        foreach ($machines as $machine) {
            $isCompactor = $machine->machine_type === 'compactor';
            $activity = $isCompactor ? CompactorBatch::query() : ComposterDeposit::query();
            $existing = $activity->where('machine_id', $machine->id)->whereBetween('created_at', [$from, $through])
                ->pluck('created_at')->mapWithKeys(fn ($at) => [$at->toDateTimeString() => true]);
            $key = $isCompactor ? 'compactor_batches' : 'composter_deposits';

            for ($day = $from->copy()->startOfDay(); $day->lt($through); $day->addDay()) {
                $dayKey = "{$machine->machine_code}:{$day->toDateString()}";
                // Balanced against the RVM volume (18 Nov 2026): compactor 2-5 batches
                // of 10-30 items per machine per day, composter 3-7 deposits.
                $quota = $isCompactor ? 2 + crc32($dayKey) % 4 : 3 + crc32($dayKey) % 5;
                for ($slot = 0; $slot < $quota; $slot++) {
                    $at = $day->copy()->addSeconds(intdiv(($slot * 2 + 1) * 86400, $quota * 2));
                    if ($at->lte($from) || $at->gt($through) || $existing->has($at->toDateTimeString())) {
                        continue;
                    }
                    $seed = "{$dayKey}:{$slot}";
                    $user = $booth && ($users->isEmpty() || crc32("booth:{$seed}") % 5 === 0)
                        ? $booth
                        : $users[crc32("user:{$seed}") % $users->count()];

                    if ($isCompactor) {
                        $items = 10 + crc32("items:{$seed}") % 21;
                        $plastic = (int) round($items * 0.7);
                        $created = $this->credits->creditCompactorBatch($user, $machine, $plastic, $items - $plastic, crc32("reject:{$seed}") % 4, $at, $runId);
                    } else {
                        $kg = (50 + crc32("weight:{$seed}") % 451) / 100;
                        $created = $this->credits->creditComposterDeposit($user, $machine, $kg, $at, $runId);
                    }
                    if ($created) $counts[$key]++;
                }
            }
        }

        return $counts;
    }
}
