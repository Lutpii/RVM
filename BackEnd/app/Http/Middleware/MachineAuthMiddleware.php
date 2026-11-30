<?php

namespace App\Http\Middleware;

use App\Models\RvmMachine;
use App\Models\RecyclingSession;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Identifies the physical machine behind a /hardware/* call from its
 * X-Machine-Key header (stored only as a SHA-256 hash). A recognised call
 * also counts as a heartbeat (last_seen_at).
 *
 *   machine.auth           401 only when config('rvm.machine_auth_enforce') is on
 *   machine.auth:required  always 401 without a valid key
 */
class MachineAuthMiddleware
{
    public function handle(Request $request, Closure $next, ?string $mode = null)
    {
        $key = (string) $request->header('X-Machine-Key', '');
        $machine = $key !== ''
            ? RvmMachine::rvmOnly()->where('api_key_hash', hash('sha256', $key))->first()
            : null;

        if ($machine) {
            $machine->forceFill(['last_seen_at' => now()])->saveQuietly();
            $request->attributes->set('machine', $machine);
            return $next($request);
        }

        // Session-aware controllers independently enforce the real-machine gate.
        // Only persisted demo sessions may use these actions without a key, even
        // when the general hardware enforcement switch is enabled.
        if ($mode !== 'required' && $this->isDemoSessionRequest($request)) {
            return $next($request);
        }

        $required = $mode === 'required' || config('rvm.machine_auth_enforce');
        if ($required) {
            return response()->json(['success' => false, 'message' => 'Unknown machine.'], 401);
        }

        Log::warning('[MachineAuth] hardware call without a valid machine key', ['path' => $request->path()]);
        return $next($request);
    }

    private function isDemoSessionRequest(Request $request): bool
    {
        if ($request->path() === 'api/hardware/session/start') {
            return RvmMachine::rvmOnly()->whereKey($request->input('machine_id'))
                ->where('is_demo', true)->exists();
        }
        if (!in_array($request->path(), ['api/hardware/capture', 'api/hardware/classify',
            'api/hardware/session/complete', 'api/hardware/session/end', 'api/hardware/deposit'], true)) {
            return false;
        }
        return RecyclingSession::where('session_code', $request->input('session_code'))
            ->where('is_demo', true)
            ->when($request->path() !== 'api/hardware/deposit',
                fn ($q) => $q->whereHas('user', fn ($q) => $q->where('email', User::GUEST_EMAIL)))->exists();
    }
}
