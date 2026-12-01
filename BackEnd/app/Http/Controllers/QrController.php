<?php

namespace App\Http\Controllers;

use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\User;
use App\Support\{MachineAudience, DemoRoleFlag};
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Carbon\Carbon;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class QrController extends Controller
{
    // How long a kiosk login QR can be scanned. Must match QR_LIFETIME_SECONDS
    // in FrontEnd/src/utils/qrToken.js, which replaces the QR on this schedule.
    public const QR_LIFETIME_SECONDS = 100;

    // Generate QR code for RVM machine display
    public function generate(string $machineCode): JsonResponse
    {
        $machine = RvmMachine::rvmOnly()->where('machine_code', $machineCode)->first();

        if (!$machine) {
            return response()->json(['success' => false, 'message' => __('messages.machine_not_found')], 404);
        }

        if ($machine->status !== 'active') {
            return response()->json(['success' => false, 'message' => __('messages.machine_inactive')], 400);
        }

        // Expire only genuinely time-expired pending QRs for this machine
        QrSession::where('machine_id', $machine->id)
            ->where('status', 'pending')
            ->where('expires_at', '<', Carbon::now())
            ->update(['status' => 'expired']);

        // Generate new token — 6 uppercase chars, still easy to type manually but
        // large enough (36^6 ≈ 2.2B combinations) to resist brute force even before
        // the qr-status rate limiter kicks in.
        $token = strtoupper(Str::random(6));

        $qrSession = QrSession::create([
            'machine_id' => $machine->id,
            'qr_token'   => $token,
            'status'     => 'pending',
            // The kiosk replaces its QR every QR_LIFETIME_SECONDS. Match the
            // server-side validity window so a QR removed from the display cannot be scanned.
            'expires_at' => Carbon::now()->addSeconds(self::QR_LIFETIME_SECONDS),
        ]);

        // Build scan URL — points to the Vue frontend /scan page
        $frontendUrl = rtrim(config('services.frontend_url', config('app.url')), '/');
        $scanUrl = "{$frontendUrl}/#/scan?token={$token}&machine={$machineCode}";

        // Generate QR image as SVG
        $qrSvg = QrCode::format('svg')
            ->size(200)
            ->errorCorrection('H')
            ->generate($scanUrl);

        return response()->json([
            'success'    => true,
            'token'      => $token,
            'scan_url'   => $scanUrl,
            'qr_svg'     => base64_encode($qrSvg),
            'machine'    => [
                'id'   => $machine->id,
                'name' => $machine->name,
                'code' => $machine->machine_code,
                'bins' => [
                    'aluminum' => $machine->aluminum_level,
                    'plastic'  => $machine->plastic_level,
                    'glass'    => $machine->glass_level,
                    'paper'    => $machine->paper_level,
                ],
            ],
            'expires_at' => $qrSession->expires_at,
        ]);
    }

    // Check QR status (polling from RVM display)
    public function status(string $token): JsonResponse
    {
        $qrSession = QrSession::with(['machine', 'scannedUser'])->where('qr_token', $token)->first();

        if (!$qrSession) {
            return response()->json(['success' => false, 'message' => __('messages.qr_token_not_found')], 404);
        }

        // expires_at means two different things depending on status: for a
        // 'pending' QR it's the QR_LIFETIME_SECONDS scan window; for a 'scanned' one it's the
        // kiosk_token's own TTL (see scan()). Either way, once it's passed the
        // session (and its kiosk_token) is dead.
        if (Carbon::now()->isAfter($qrSession->expires_at) && $qrSession->status !== 'expired') {
            $qrSession->update(['status' => 'expired']);
        }

        $sessionData = null;
        if ($qrSession->status === 'scanned' && $qrSession->scanned_by) {
            $recyclingSession = RecyclingSession::with(['user', 'machine'])
                ->where('user_id', $qrSession->scanned_by)
                ->where('status', 'active')
                // A kiosk only ever picks up a session on its own machine.
                ->where('machine_id', $qrSession->machine_id)
                ->first();

            if ($recyclingSession) {
                $u = $recyclingSession->user;
                $m = $recyclingSession->machine;
                $sessionData = [
                    'session_code'   => $recyclingSession->session_code,
                    'user_name'      => $u->name,
                    'current_points' => $u->total_points,
                    'start_points'   => $recyclingSession->start_points,
                    'points_earned'  => $recyclingSession->points_earned,
                    'total_items'    => $recyclingSession->total_items,
                    'machine'        => [
                        'id'             => $m->id,
                        'name'           => $m->name,
                        'location'       => $m->location_name,
                        'aluminum_level' => $m->aluminum_level,
                        'plastic_level'  => $m->plastic_level,
                        'glass_level'    => $m->glass_level,
                        'paper_level'    => $m->paper_level,
                    ],
                    'started_at' => $recyclingSession->started_at,
                ];
            }
        }

        return response()->json([
            'success'          => true,
            'status'           => $qrSession->status,
            // #9: who scanned is only told while the grant is live; an expired QR reveals nothing.
            'user_name'        => $qrSession->status === 'scanned' ? $qrSession->scannedUser?->name : null,
            'theme_preference' => $qrSession->status === 'scanned' ? $qrSession->scannedUser?->theme_preference : null,
            // Only handed out while the session is actually live — once it flips
            // to 'expired' above, the kiosk has no further use for this value and
            // there's no reason to keep echoing a dead (or brute-forced) token.
            'kiosk_token'      => $qrSession->status === 'scanned' ? $qrSession->kiosk_token : null,
            'session'          => $sessionData,
        ]);
    }

    // User scans QR code → link session
    public function scan(Request $request): JsonResponse
    {
        $request->validate(['token' => 'required|string']);

        return DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $request->setUserResolver(fn () => $user);
            $qrSession = QrSession::query()
                ->where('qr_token', $request->token)
                ->where('status', 'pending')
                ->lockForUpdate()->first();

            if (!$qrSession) {
                return response()->json(['success' => false, 'message' => __('messages.qr_invalid_or_expired')], 400);
            }

            if (Carbon::now()->isAfter($qrSession->expires_at)) {
                $qrSession->update(['status' => 'expired']);
                return response()->json(['success' => false, 'message' => __('messages.qr_expired')], 400);
            }

            $machine = RvmMachine::rvmOnly()->whereKey($qrSession->machine_id)->lockForUpdate()->first();
            if (!$machine || $machine->status !== 'active') {
                return response()->json(['success' => false, 'message' => __('messages.machine_not_active')], 400);
            }
            if ($user->isDemo() && (!$machine->is_demo || !DemoRoleFlag::allows($user))) {
                $code = !$machine->is_demo ? 'demo_account_real_machine' : 'demo_paused';
                return response()->json(['success' => false, 'code' => $code, 'message' => __('messages.'.$code)], 403);
            }

            // One active session per user across every machine: leave the QR pending.
            $elsewhere = RecyclingSession::with('machine')
                ->where('user_id', $user->id)->where('status', 'active')
                ->where('machine_id', '!=', $qrSession->machine_id)->first();
            if ($elsewhere) {
                if (!MachineAudience::visible($elsewhere, $request) || ($machine->is_demo && MachineAudience::realPhone($request))) {
                    return MachineAudience::conflict();
                }
                $name = $elsewhere->machine?->name;
                return response()->json([
                    'success'      => false,
                    'code'         => 'active_session_elsewhere',
                    'message'      => __('messages.active_session_elsewhere', ['machine' => $name]),
                    'session_code' => $elsewhere->session_code,
                    'machine_name' => $name,
                ], 409);
            }

            $kioskToken = Str::random(64);
            // Re-purpose expires_at as the kiosk_token's own TTL once scanned — a kiosk
            // session has no business staying authenticatable longer than one visit.
            $qrSession->update([
                'status'      => 'scanned',
                'scanned_by'  => $user->id,
                'kiosk_token' => $kioskToken,
                'expires_at'  => Carbon::now()->addHours(2),
            ]);

            if ($machine->is_demo && MachineAudience::realPhone($request)) return response()->json(['continuation' => 'kiosk']);

            return response()->json([
                'success'    => true,
                'message'    => __('messages.qr_scanned'),
                'machine_id' => $machine->id,
                'machine'    => [
                    'id'            => $machine->id,
                    'name'          => $machine->name,
                    'location'      => $machine->location_name,
                    'aluminum_level'=> $machine->aluminum_level,
                    'plastic_level' => $machine->plastic_level,
                    'glass_level'   => $machine->glass_level,
                    'paper_level'   => $machine->paper_level,
                ],
                'user'       => [
                    'id'           => $user->id,
                    'name'         => $user->name,
                    'total_points' => $user->total_points,
                ],
            ]);
        }, 3);
    }
}
