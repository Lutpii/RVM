<?php

namespace App\Services;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\User;
use App\Support\ReportingScope;

class UserImpactService
{
    public function carbonFor(User $user, bool $platform = false): float
    {
        return $this->summaryFor($user, $platform)['carbon'];
    }

    /** @return array{items: int, carbon: float} */
    public function summaryFor(User $user, bool $platform = false): array
    {
        $scope = $user->isDemo() ? 'demo' : 'real';
        $counts = ReportingScope::transactions($user->transactions()->getQuery(), $scope)->where('is_valid', true)
            ->whereHas('machine', fn ($machine) => $machine->rvmOnly())
            ->selectRaw('material_selected, COUNT(*) AS total')
            ->groupBy('material_selected')->pluck('total', 'material_selected');

        $carbon = CarbonService::forCounts($counts);
        if ($platform && config('platform.enabled')) {
            $carbon += ReportingScope::platformBatches(CompactorBatch::query(), $scope)->where('user_id', $user->id)->sum('carbon_kg');
            $carbon += ReportingScope::platformDeposits(ComposterDeposit::query(), $scope)->where('user_id', $user->id)->sum('carbon_kg');
        }

        return ['items' => (int) $counts->sum(), 'carbon' => round($carbon, 3)];
    }
}
