<?php

namespace App\Http\Controllers;

use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Services\CarbonService;
use App\Support\LandingShowcase;
use App\Support\ReportingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Numbers for the public landing page: lifetime items and CO2 across all
 * machines, and this month's CO2 split by material. No personal data, so no
 * login; cached briefly because every visitor of the landing page asks.
 */
class PublicStatsController extends Controller
{
    // Glass is no longer accepted; old accepted glass rows are left out too,
    // so the landing page only ever talks about these three.
    private const MATERIALS = ['plastic', 'aluminum', 'paper'];

    public function show(): JsonResponse
    {
        $mode = LandingShowcase::mode();
        $stats = Cache::remember("rvm:public_stats:$mode:v3", now()->addMinutes(5), function () use ($mode) {
            $real = $this->figures('real');
            if ($mode === 'real') return $real;

            // Showcase: totals are real + demo; the parts let the page tag the demo share.
            $demo = $this->figures('demo');
            return LandingShowcase::sum($real, $demo, 2) + ['showcase' => true, 'parts' => ['real' => $real, 'demo' => $demo]];
        });

        return response()->json(['success' => true, 'stats' => $stats]);
    }

    private function figures(string $scope): array
    {
        $allTime = $this->countsByMaterial($scope, null);
        $month = $this->countsByMaterial($scope, now()->startOfMonth());

        $monthByMaterial = [];
        $monthItems = [];
        foreach (self::MATERIALS as $m) {
            $monthByMaterial[$m] = round(($month[$m] ?? 0) * CarbonService::forMaterial($m), 2);
            $monthItems[$m] = (int) ($month[$m] ?? 0);
        }

        return [
            'items_recycled'  => array_sum($allTime),
            'carbon_saved_kg' => $this->carbon($allTime),
            'machines'        => ReportingScope::machines(RvmMachine::rvmOnly(), $scope)->count(),
            'month' => [
                'year'            => (int) now()->year,
                'month'           => (int) now()->month,
                'items_recycled'  => array_sum($month),
                'carbon_saved_kg' => $this->carbon($month),
                'carbon_by_material_kg' => $monthByMaterial,
                // The legacy landing page bar shows items by material.
                'items_by_material'     => $monthItems,
            ],
        ];
    }

    /** @return array<string, int> accepted items per material */
    private function countsByMaterial(string $scope, $since): array
    {
        $q = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)->whereIn('material_selected', self::MATERIALS)
            ->whereHas('machine', fn ($machine) => $machine->rvmOnly());
        if ($since) $q->where('created_at', '>=', $since);

        return $q->selectRaw('material_selected, COUNT(*) AS n')
            ->groupBy('material_selected')
            ->pluck('n', 'material_selected')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    private function carbon(array $counts): float
    {
        return round(CarbonService::forCounts($counts), 2);
    }
}
