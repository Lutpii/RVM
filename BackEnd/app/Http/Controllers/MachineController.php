<?php

namespace App\Http\Controllers;

use App\Models\RvmMachine;
use App\Support\MachineAudience;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class MachineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $machines = MachineAudience::machines(RvmMachine::rvmOnly(), MachineAudience::viewer($request))->where('status', 'active')
            ->select(['id','machine_code','name','location_name','location_id','latitude','longitude','status',
                      'aluminum_level','plastic_level','glass_level','paper_level',
                      // heartbeat state for the recycler view (U06); the key hash stays hidden
                      'last_seen_at','fault_active','is_demo'])
            ->with('location:id,name,spot,latitude,longitude')
            ->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('id')
            ->get()->map(function (RvmMachine $machine) {
                $station = $machine->location;

                return $machine->makeVisible('location_id')->attributesToArray() + ['station' => $station ? [
                    'id' => $station->id,
                    'name' => $station->name,
                    'spot' => $station->spot,
                    'latitude' => $station->latitude === null ? null : (float) $station->latitude,
                    'longitude' => $station->longitude === null ? null : (float) $station->longitude,
                ] : null];
            });

        return response()->json(['success' => true, 'machines' => $machines]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $machine = MachineAudience::machines(RvmMachine::rvmOnly(), MachineAudience::viewer($request))->find($id);
        if (!$machine) {
            return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);
        }
        return response()->json(['success' => true, 'machine' => $machine]);
    }

    public function kiosk(string $code): JsonResponse
    {
        $machine = RvmMachine::rvmOnly()->where('machine_code', $code)
            ->first(['id', 'machine_code', 'is_demo', 'status']);
        if (!$machine) return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);
        return response()->json($machine);
    }

    // POST /hardware/heartbeat (machine.auth:required). The middleware already
    // stamped last_seen_at; this records the machine's fault state (A02/A05).
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fault'        => 'present|nullable|boolean',
            'fault_reason' => 'nullable|string|max:255',
        ]);

        /** @var RvmMachine $machine */
        $machine = $request->attributes->get('machine');
        // Unknown observations prove liveness only; the middleware stamped last_seen_at.
        if ($validated['fault'] === null) {
            return response()->json(['success' => true, 'server_time' => now()->toIso8601String()]);
        }
        $fault = (bool) $validated['fault'];

        if ($fault) {
            $machine->forceFill([
                'fault_active' => true,
                'fault_reason' => $validated['fault_reason'] ?? null,
                // keep the original start time while the same fault persists
                'fault_since'  => $machine->fault_active ? $machine->fault_since : now(),
            ]);
        } else {
            $machine->forceFill(['fault_active' => false, 'fault_reason' => null, 'fault_since' => null]);
        }
        $changed = $machine->isDirty('fault_active');
        $machine->saveQuietly();
        if ($changed) {
            \App\Support\SecurityLog::machineFault($machine, $fault, $fault ? ($validated['fault_reason'] ?? null) : null);
        }

        return response()->json(['success' => true, 'server_time' => now()->toIso8601String()]);
    }
}
