<?php

namespace App\Http\Controllers;

use App\Models\RecyclingSession;
use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
use App\Support\{MachineAudience, DemoRoleFlag};
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class SessionController extends Controller
{
    // Start a new recycling session
    public function start(Request $request): JsonResponse
    {
        $request->validate([
            'machine_id' => 'sometimes|required|integer',
            'qr_token'   => 'required|string',
        ]);

        $userId  = $request->user()->id;
        return DB::transaction(function () use ($userId, $request): JsonResponse {
            \App\Support\OpsPause::assertOpen();
            // Serialize session starts even when the user has no session row yet.
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $request->setUserResolver(fn () => $user);
            if (!$user->canEarnOrSpend()) {
                return response()->json(['success' => false, 'code' => 'invalid_request',
                    'message' => __('messages.invalid_request')], 403);
            }
            $qr = QrSession::where('qr_token', $request->qr_token)
                ->where('scanned_by', $user->id)
                ->when($request->has('machine_id'), fn ($q) => $q->where('machine_id', $request->machine_id))
                ->where('status', 'scanned')->where('expires_at', '>', now())
                ->lockForUpdate()->first();
            if (!$qr) {
                return response()->json(['success' => false, 'code' => 'qr_mismatch',
                    'message' => __('messages.qr_mismatch')], 403);
            }
            $existing = RecyclingSession::where('user_id', $user->id)
                ->where('status', 'active')->lockForUpdate()->first();

            $machine = RvmMachine::rvmOnly()->whereKey($qr->machine_id)->lockForUpdate()->first();
            if (!$machine) return response()->json(['success' => false, 'message' => __('messages.machine_not_found')], 404);
            if ($machine->status !== 'active') {
                return response()->json(['success' => false, 'message' => __('messages.machine_not_active')], 400);
            }
            if ($user->isDemo() && (!$machine->is_demo || !DemoRoleFlag::allows($user))) {
                $code = !$machine->is_demo ? 'demo_account_real_machine' : 'demo_paused';
                return response()->json(['success' => false, 'code' => $code, 'message' => __('messages.'.$code)], 403);
            }
            if ($existing) {
                if (!MachineAudience::visible($existing, $request) || ($machine->is_demo && MachineAudience::realPhone($request))) {
                    return MachineAudience::conflict();
                }
                // One active session per user across every machine (real and demo).
                if ($existing->machine_id !== $machine->id) {
                    $other = RvmMachine::find($existing->machine_id);
                    return response()->json([
                        'success'      => false,
                        'code'         => 'active_session_elsewhere',
                        'message'      => __('messages.active_session_elsewhere', ['machine' => $other?->name]),
                        'session_code' => $existing->session_code,
                        'machine_name' => $other?->name,
                    ], 409);
                }
                return response()->json(['success' => false, 'message' => __('messages.active_session_exists'), 'session_code' => $existing->session_code], 400);
            }

            $sessionCode = 'RVM-' . strtoupper(Str::random(12));

            $session = new RecyclingSession([
                'session_code'  => $sessionCode,
                'user_id'       => $user->id,
                'machine_id'    => $machine->id,
                'status'        => 'active',
                'start_points'  => $user->total_points,
                'end_points'    => $user->total_points,
                'points_earned' => 0,
                'total_items'   => 0,
                'started_at'    => Carbon::now(),
            ]);
            $currency = $machine->is_demo ? ($user->isDemo() ? 'demo' : 'none') : 'real';
            $session->forceFill(['is_demo' => $machine->is_demo, 'credit_currency' => $currency,
                'demo_start_points' => $currency === 'demo' ? $user->demo_total_points : 0,
                'demo_end_points' => $currency === 'demo' ? $user->demo_total_points : 0, 'demo_points_earned' => 0])->save();

            if ($machine->is_demo && MachineAudience::realPhone($request)) return response()->json(['continuation' => 'kiosk']);

            return response()->json([
                'success'      => true,
                'message'      => __('messages.session_started'),
                'session_code' => $sessionCode,
                'session'      => $this->formatSession($session, $user, $machine),
            ]);
        }, 3);
    }

    // Get session details
    public function show(Request $request, string $sessionCode): JsonResponse
    {
        $session = RecyclingSession::with(['machine', 'transactions'])
            ->where('session_code', $sessionCode)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$session || !MachineAudience::visible($session, $request)) {
            return response()->json(['success' => false, 'message' => __('messages.session_not_found')], 404);
        }

        return response()->json([
            'success' => true,
            'session' => $this->formatSession($session, $request->user(), $session->machine),
        ]);
    }

    // Lightweight poll: lets the kiosk notice the phone ended the session.
    public function status(Request $request, string $sessionCode): JsonResponse
    {
        $session = RecyclingSession::where('session_code', $sessionCode)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$session || !MachineAudience::visible($session, $request)) {
            return response()->json(['success' => false, 'message' => __('messages.session_not_found')], 404);
        }

        return response()->json([
            'success'  => true,
            'status'   => $session->status,
            'ended_at' => $session->ended_at,
            'credit_currency' => $session->creditCurrency(),
        ]);
    }

    // End session
    public function end(Request $request, string $sessionCode): JsonResponse
    {
        return DB::transaction(function () use ($request, $sessionCode) {
            // Same order as ItemCreditService, with current reads after lock waits.
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $session = RecyclingSession::query()
                ->where('session_code', $sessionCode)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->lockForUpdate()->first();

            if (!$session || !MachineAudience::visible($session, $request)) {
                return response()->json(['success' => false, 'message' => __('messages.active_session_not_found')], 404);
            }

            $txns = $session->transactions()->lockForUpdate()->get();
            $session->update([
                'end_points' => (int) $user->total_points,
                'points_earned' => $txns->where('is_valid', true)->sum('points_earned')
                    - $txns->where('is_valid', false)->sum('points_deducted'),
                'total_items' => $txns->where('is_valid', true)->count(),
                'status' => 'completed', 'ended_at' => Carbon::now(),
            ]);
            // Ending only closes the receipt: item credits already moved every point.
            if ($session->creditCurrency() === 'demo') {
                $session->forceFill(['demo_points_earned' => (int) $txns->sum('demo_points_earned'),
                    'demo_end_points' => (int) $user->demo_total_points])->save();
            }
            $session->endKioskToken();

            return response()->json([
                'success' => true,
                'message' => __('messages.session_ended'),
                'session' => $this->formatSession($session, $user, $session->machine),
            ]);
        }, 3);
    }

    // Session summary
    public function summary(Request $request, string $sessionCode): JsonResponse
    {
        $session = RecyclingSession::with(['machine', 'transactions'])
            ->where('session_code', $sessionCode)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$session || !MachineAudience::visible($session, $request)) {
            return response()->json(['success' => false, 'message' => __('messages.session_not_found')], 404);
        }

        $user = $request->user();

        return response()->json([
            'success' => true,
            'summary' => [
                'session_code'  => $session->session_code,
                'user_name'     => $user->name,
                'machine_name'  => $session->machine->name,
                'start_points'  => $session->start_points,
                'end_points'    => $session->end_points,
                'points_earned' => $session->points_earned,
                'total_items'   => $session->total_items,
                'started_at'    => $session->started_at,
                'ended_at'      => $session->ended_at,
                'credit_currency'    => $session->creditCurrency(),
                'demo_start_points'  => (int) $session->demo_start_points,
                'demo_end_points'    => (int) $session->demo_end_points,
                'demo_points_earned' => (int) $session->demo_points_earned,
                'transactions'  => $session->transactions->map(fn($t) => [
                    // per-item receipt reference (U02)
                    'id'             => $t->id,
                    'created_at'     => $t->created_at?->toIso8601String(),
                    // A confident reject shows the class the AI saw (e.g. bricks);
                    // 'unknown' (AI below 60 %) stays "Not recognised".
                    'material'       => $t->material_selected === 'reject' && $t->ai_detected_type
                        && !in_array($t->ai_detected_type, ['unknown', 'reject'], true)
                        ? $t->ai_detected_type : $t->material_selected,
                    'weight'         => $t->weight_grams,
                    'points_earned'  => $t->points_earned,
                    'demo_points_earned' => (int) $t->demo_points_earned,
                    'points_deducted'=> $t->points_deducted,
                    'is_valid'       => $t->is_valid,
                    'carbon_saved'   => $t->is_valid ? \App\Services\CarbonService::forMaterial($t->material_selected) : 0.0,
                ]),
            ],
        ]);
    }

    private function formatSession(RecyclingSession $session, User $user, RvmMachine $machine): array
    {
        return [
            'session_code'  => $session->session_code,
            'status'        => $session->status,
            'user_name'     => $user->name,
            'current_points'=> $user->total_points,
            'end_points'    => $session->end_points,
            'start_points'  => $session->start_points,
            'points_earned' => $session->points_earned,
            'total_items'   => $session->total_items,
            // credited_points/total_points stay real; DEMO amounts have their own fields.
            'credit_currency'    => $session->creditCurrency(),
            'current_demo_points'=> (int) $user->demo_total_points,
            'demo_start_points'  => (int) $session->demo_start_points,
            'demo_end_points'    => (int) $session->demo_end_points,
            'demo_points_earned' => (int) $session->demo_points_earned,
            'machine'       => [
                'id'            => $machine->id,
                'name'          => $machine->name,
                'location'      => $machine->location_name,
                'aluminum_level'=> $machine->aluminum_level,
                'plastic_level' => $machine->plastic_level,
                'glass_level'   => $machine->glass_level,
                'paper_level'   => $machine->paper_level,
            ],
            'started_at'    => $session->started_at,
        ];
    }
}
