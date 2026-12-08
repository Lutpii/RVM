<?php

namespace App\Http\Controllers;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Services\CarbonService;
use App\Services\PlatformTelemetry;
use App\Support\ReportingScope;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PlatformController extends Controller
{
    public function locations(\Illuminate\Http\Request $request, PlatformTelemetry $telemetry): JsonResponse
    {
        $request->validate(['schema' => 'sometimes|required|string|in:stations_v2'], [
            'schema.required' => __('messages.discovery_schema_invalid'),
            'schema.string' => __('messages.discovery_schema_invalid'),
            'schema.in' => __('messages.discovery_schema_invalid'),
        ]);
        $canonical = $request->input('schema') === 'stations_v2';
        $now = now();
        // Already in admin display order, so every groupBy below keeps that order:
        // a station sits where its first machine is, a place where its first machine is.
        $machines = \App\Support\MachineAudience::machines(RvmMachine::query(), \App\Support\MachineAudience::viewer($request))
            ->where('status', 'active')->when(!$canonical, fn ($query) => $query->whereNotNull('location_id'))
            ->with('location')->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('id')
            ->get();

        if ($canonical) {
            $stations = $machines->groupBy(fn (RvmMachine $machine) => $machine->location_id === null
                ? 'unassigned:'.$machine->id : 'location:'.$machine->location_id)
                ->map(function ($group, $id) use ($telemetry, $now) {
                    $machine = $group->first();
                    $station = $machine->location;

                    return [
                        'id' => $id,
                        'name' => $station ? $station->name : $machine->name,
                        'spot' => $station ? $station->spot : $machine->location_name,
                        // Only a canonical station can supply a v2 navigation pin.
                        'latitude' => $station?->latitude === null ? null : (float) $station->latitude,
                        'longitude' => $station?->longitude === null ? null : (float) $station->longitude,
                        'machines' => $group->map(fn (RvmMachine $member) => $this->discoveryMachine($member, $telemetry, $now)
                            + ['location_name' => $member->location_name])->values(),
                    ];
                })->values();

            return response()->json(['success' => true, 'schema_version' => 2, 'stations' => $stations]);
        }

        // One card per station name (e.g. "RVM UMPSA Gambang"); inside it one place per
        // location (Main Lobby, Library, ...) with that place's machines.
        $stations = $machines->groupBy('name')->map(fn ($named, $name) => [
            'id' => $name,
            'name' => $name,
            'places' => $named->groupBy('location_id')
                ->map(fn ($group) => $this->place($group, $telemetry, $now))->values(),
        ])->values();

        return response()->json(['success' => true, 'stations' => $stations]);
    }

    private function place($group, PlatformTelemetry $telemetry, Carbon $now): array
    {
        $location = $group->first()->location;

        return [
            'id' => $group->first()->location_id . ':' . $group->first()->name,
            'location' => $location->name,
            // The place's own machine coordinates (exact pin, follows Edit Machine);
            // the shared Location row is only a fallback, since its name can repeat
            // across campuses (e.g. "Main Lobby").
            ...$this->placeCoordinates($group, $location),
            'machines' => $group->map(fn (RvmMachine $machine) => $this->discoveryMachine($machine, $telemetry, $now))->values(),
        ];
    }

    private function discoveryMachine(RvmMachine $machine, PlatformTelemetry $telemetry, Carbon $now): array
    {
        $row = [
            'id' => $machine->id,
            'machine_code' => $machine->machine_code,
            'name' => $machine->name,
            'machine_type' => $machine->machine_type,
            'status' => $telemetry->status($machine, $now),
            'fill_level' => $telemetry->fillLevel($machine, $now),
            'is_demo' => $machine->is_demo,
            'last_seen_at' => $machine->last_seen_at,
            'fault_active' => $machine->fault_active,
        ];

        if ($machine->machine_type === 'rvm') {
            $row['bins'] = [
                'aluminum' => (float) $machine->aluminum_level,
                'plastic' => (float) $machine->plastic_level,
                'paper' => (float) $machine->paper_level,
            ];
        }

        return $row;
    }

    /** @return array{latitude: ?float, longitude: ?float} */
    private function placeCoordinates($machines, $location): array
    {
        $pinned = $machines->first(fn (RvmMachine $m) => $m->latitude !== null && $m->longitude !== null);
        $source = $pinned ?? $location;

        return [
            'latitude' => $source->latitude === null ? null : (float) $source->latitude,
            'longitude' => $source->longitude === null ? null : (float) $source->longitude,
        ];
    }

    public function stats(): JsonResponse
    {
        $mode = \App\Support\LandingShowcase::mode();
        $stats = Cache::remember("rvm:platform_stats:$mode:v1", now()->addMinutes(5), function () use ($mode) {
            $real = $this->figures('real');
            if ($mode === 'real') return $real;

            // Showcase: totals are real + demo; the parts let the page tag the demo share.
            $demo = $this->figures('demo');
            return \App\Support\LandingShowcase::sum($real, $demo) + ['showcase' => true, 'parts' => ['real' => $real, 'demo' => $demo]];
        });

        return response()->json(['success' => true, 'stats' => $stats]);
    }

    private function figures(string $scope): array
    {
        $counts = ReportingScope::machines(RvmMachine::query(), $scope)->selectRaw('machine_type, COUNT(*) AS total')
            ->groupBy('machine_type')->pluck('total', 'machine_type');
        $machines = [];
        foreach (RvmMachine::TYPES as $type) {
            $machines[$type] = (int) ($counts[$type] ?? 0);
        }

        $month = $this->carbonByType($scope, now()->startOfMonth());

        return [
            'carbon_saved_kg' => round(array_sum($this->carbonByType($scope)), 3),
            'machines' => $machines,
            'month' => [
                'carbon_saved_kg' => round(array_sum($month), 3),
                'carbon_by_machine_kg' => $month,
            ],
        ];
    }

    private function carbonByType(string $scope, ?Carbon $since = null): array
    {
        $rvm = CarbonService::forCounts(
            ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', true)->whereIn('material_selected', ['aluminum', 'plastic', 'paper'])
                ->whereHas('machine', fn ($machine) => $machine->rvmOnly())
                ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
                ->selectRaw('material_selected, COUNT(*) AS total')->groupBy('material_selected')
                ->pluck('total', 'material_selected')
        );

        return [
            'rvm' => round($rvm, 3),
            'compactor' => round((float) ReportingScope::platformBatches(CompactorBatch::query(), $scope)->when($since, fn ($query) => $query->where('created_at', '>=', $since))->sum('carbon_kg'), 3),
            'composter' => round((float) ReportingScope::platformDeposits(ComposterDeposit::query(), $scope)->when($since, fn ($query) => $query->where('created_at', '>=', $since))->sum('carbon_kg'), 3),
        ];
    }
}
