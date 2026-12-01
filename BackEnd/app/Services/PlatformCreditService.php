<?php

namespace App\Services;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\RvmMachine;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use App\Support\{DemoRoleFlag, OpsPause};

class PlatformCreditService
{
    public function __construct(private PlatformSettingsService $settings, private CompactorSettingsService $compactor)
    {
    }

    public function creditCompactorBatch(
        User $user, RvmMachine $machine, int $plastic, int $aluminum, int $nonTarget, ?Carbon $at = null, ?int $runId = null
    ): ?CompactorBatch {
        $this->requireMachineType($machine, 'compactor');
        if (min($plastic, $aluminum, $nonTarget) < 0) {
            throw new InvalidArgumentException('Item counts must be nonnegative.');
        }

        $config = $this->compactor->load();
        $points = $plastic * $config['points_plastic'] + $aluminum * $config['points_aluminum'];
        $carbon = $plastic * CarbonService::forMaterial('plastic') + $aluminum * CarbonService::forMaterial('aluminum');

        return DB::transaction(function () use ($user, $machine, $plastic, $aluminum, $nonTarget, $points, $carbon, $at, $runId) {
            OpsPause::assertOpen();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (!$user->isDemo() || $user->account_status !== 'active' || !DemoRoleFlag::allows($user) || !DemoRoleFlag::ticksEnabled()) return null;
            $machine = RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            if (!$machine->is_demo || $machine->status !== 'active') return null;
            $at = ($at ?? now())->copy();
            $sources = app(DemoSources::class);
            $runId ??= $sources->run('platform-'.$at->copy()->utc()->format('Ymd'), 'platform', 0, $at->copy()->startOfDay(), $at->copy()->endOfDay());
            $key = 'platform-batch:'.$machine->machine_code.':'.$at->copy()->utc()->format('Y-m-d\TH:i');
            $source = $sources->reserve($runId, $key, 'compactor_batches');
            if ($source === null) return null;
            $batch = CompactorBatch::create([
                'user_id' => $user->id,
                'machine_id' => $machine->id,
                'plastic_count' => $plastic,
                'aluminum_count' => $aluminum,
                'non_target_count' => $nonTarget,
                'points_earned' => $points,
                'carbon_kg' => round($carbon, 3),
                'is_demo' => true,
                'created_at' => $at ?? now(),
            ]);

            $sources->attach($source, $batch->id);
            if ($points > 0) {
                $entry = app(DemoWallet::class)->credit($user, $points, $key, 'compactor', $batch->id);
                $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
                $ledgerSource = $sources->reserve($runId, 'platform-ledger:'.$source, 'demo_points_history');
                $sources->attach($ledgerSource, $entry->id);
            }
            return $batch;
        }, 3);
    }

    public function creditComposterDeposit(User $user, RvmMachine $machine, float $kg, ?Carbon $at = null, ?int $runId = null): ?ComposterDeposit
    {
        $this->requireMachineType($machine, 'composter');
        $kg = round($kg, 2);
        if (!is_finite($kg) || $kg <= 0 || $kg > 999999.99) {
            throw new InvalidArgumentException('Composter weight is out of range.');
        }

        $settings = $this->settings->load();
        $points = (int) round($kg * $settings['composter_points_per_kg']);
        $carbon = round($kg * $settings['composter_kg_co2_per_kg'], 3);

        return DB::transaction(function () use ($user, $machine, $kg, $points, $carbon, $at, $runId) {
            OpsPause::assertOpen();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (!$user->isDemo() || $user->account_status !== 'active' || !DemoRoleFlag::allows($user) || !DemoRoleFlag::ticksEnabled()) return null;
            $machine = RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            if (!$machine->is_demo || $machine->status !== 'active') return null;
            $at = ($at ?? now())->copy();
            $sources = app(DemoSources::class);
            $runId ??= $sources->run('platform-'.$at->copy()->utc()->format('Ymd'), 'platform', 0, $at->copy()->startOfDay(), $at->copy()->endOfDay());
            $key = 'platform-deposit:'.$machine->machine_code.':'.$at->copy()->utc()->format('Y-m-d\TH:i');
            $source = $sources->reserve($runId, $key, 'composter_deposits');
            if ($source === null) return null;
            $deposit = ComposterDeposit::create([
                'user_id' => $user->id,
                'machine_id' => $machine->id,
                'weight_kg' => $kg,
                'points_earned' => $points,
                'carbon_kg' => $carbon,
                'is_demo' => true,
                'created_at' => $at ?? now(),
            ]);

            $sources->attach($source, $deposit->id);
            if ($points > 0) {
                $entry = app(DemoWallet::class)->credit($user, $points, $key, 'composter', $deposit->id);
                $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
                $ledgerSource = $sources->reserve($runId, 'platform-ledger:'.$source, 'demo_points_history');
                $sources->attach($ledgerSource, $entry->id);
            }
            return $deposit;
        }, 3);
    }

    private function requireMachineType(RvmMachine $machine, string $type): void
    {
        if ($machine->machine_type !== $type) {
            throw new InvalidArgumentException("A {$type} machine is required.");
        }
    }

}
