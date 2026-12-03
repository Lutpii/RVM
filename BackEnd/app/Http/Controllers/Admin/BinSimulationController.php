<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SettingsStore;
use App\Support\{AdminAudit, BinSimulation, OpsPause};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class BinSimulationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'settings' => app(BinSimulation::class)->load()]);
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->validate(array_fill_keys(array_keys(BinSimulation::DEFAULTS), ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2']));
        $after = array_map(fn ($n) => (float) $n, $input);
        DB::transaction(function () use ($request, $after) {
            OpsPause::assertOpen();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            $store = app(SettingsStore::class);
            $before = $store->initialize('bin_simulation', BinSimulation::DEFAULTS);
            $store->put('bin_simulation', $after);
            AdminAudit::record($actor, 'bin_simulation_updated', 'settings', 0, 'Updated estimated bin height increments',
                ['before' => $before, 'after' => $after], ['binSimulation', []]);
        }, 3);
        return response()->json(['success' => true, 'settings' => $after]);
    }
}
