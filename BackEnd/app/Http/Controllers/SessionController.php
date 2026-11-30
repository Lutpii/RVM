<?php

namespace App\Http\Controllers;

use App\Models\RecyclingSession;
use App\Models\QrSession;
use App\Models\RvmMachine;
use App\Models\User;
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
            'machine_id' => 'required|exists:rvm_machines,id,machine_type,rvm',
            'qr_token'   => 'required|string',
        ]);

        $userId  = $request->user()->id;
        $machine = RvmMachine::find($request->machine_id);

        if ($machine->status !== 'active') {
            return response()->json(['success' => false, 'message' => __('messages.machine_not_active')], 400);
        }

        return DB::transaction(function () use ($userId, $machine, $request): JsonResponse {
            // Serialize session starts even when the user has no session row yet.
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $qr = QrSession::where('qr_token', $request->qr_token)
                ->where('scanned_by', $user->id)->where('machine_id', $machine->id)
                ->where('status', 'scanned')->where('expires_at', '>', now())
                ->lockForUpdate()->first();
            if (!$qr) {
                return response()->json(['success' => false, 'code' => 'qr_mismatch',
                    'message' => __('messages.qr_mismatch')], 403);
            }
            $existing = RecyclingSession::where('user_id', $user->id)
                ->where('status', 'active')->lockForUpdate()->first();

            if ($existing) {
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

            $session = RecyclingSession::create([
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

        if (!$session) {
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

        if (!$session) {
            return response()->json(['success' => false, 'message' => __('messages.session_not_found')], 404);
        }

        return response()->json([
            'success'  => true,
            'status'   => $session->status,
            'ended_at' => $session->ended_at,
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

            if (!$session) {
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

        if (!$session) {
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
