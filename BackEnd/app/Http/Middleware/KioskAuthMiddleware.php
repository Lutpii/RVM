<?php

namespace App\Http\Middleware;

use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\TransientToken;

class KioskAuthMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $kioskToken = $request->header('X-Kiosk-Token');

        Log::info('[KioskAuth] path=' . $request->path() . ' token=' . ($kioskToken ? substr($kioskToken, 0, 8) . '...' : 'NONE'));

        if ($kioskToken) {
            $qrSession = QrSession::with('scannedUser')
                ->where('kiosk_token', $kioskToken)
                ->whereNotNull('scanned_by')
                ->where('status', 'scanned')
                ->where('expires_at', '>', now())
                ->first();

            Log::info('[KioskAuth] session_found=' . ($qrSession ? 'YES id=' . $qrSession->id : 'NO') . ' user=' . ($qrSession?->scannedUser?->name ?? 'none'));

            if ($qrSession && $qrSession->scannedUser) {
                $machineId = $request->input('machine_id');
                $matches = $machineId === null || (is_scalar($machineId) && (string) $machineId === (string) $qrSession->machine_id);
                // Body/query input must never mask a different route identity.
                foreach ([$request->input('session_code'), $request->route('sessionCode')] as $sessionCode) {
                    if ($sessionCode !== null) {
                        $matches = $matches && is_string($sessionCode) && RecyclingSession::where('session_code', $sessionCode)
                            ->where('user_id', $qrSession->scanned_by)->where('machine_id', $qrSession->machine_id)->exists();
                    }
                }
                if ($request->hasHeader('X-Machine-Key')) {
                    $matches = $matches && RvmMachine::rvmOnly()->whereKey($qrSession->machine_id)
                        ->where('api_key_hash', hash('sha256', (string) $request->header('X-Machine-Key')))->exists();
                }
                if (!$matches) {
                    return response()->json(['success' => false, 'code' => 'kiosk_machine_mismatch',
                        'message' => __('messages.kiosk_machine_mismatch')], 403);
                }
                $user = $qrSession->scannedUser;
                $user->withAccessToken(new TransientToken);
                // Set user on both the sanctum guard and the request resolver
                Auth::guard('sanctum')->setUser($user);
                Auth::setUser($user);
                $request->setUserResolver(fn() => $user);
                // A kiosk_token proves "this device is near a scanned session," not
                // "this is the account holder acting with full intent" — never let
                // it reach the admin group, even if the scanned user is staff.
                $request->attributes->set('via_kiosk_token', true);
            }
        }

        return $next($request);
    }
}
