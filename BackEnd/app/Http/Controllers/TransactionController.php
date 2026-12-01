<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\DetectionLog;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\AiService;
use App\Services\CompactorSettingsService;
use App\Support\RealMachineGate;
use App\Support\MachineAudience;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    // Points per item come from RewardConfigService::pointsFor() (configured amount,
    // random 15-20 fallback), shared with the platform compactor.

    const BIN_FULL_THRESHOLD = 90; // 90% = full

    // Demo kiosk tiles (FrontEnd utils/kioskDemo.js DEMO_ITEMS); glass is shown as rejected.
    const DEMO_MATERIALS = ['plastic', 'aluminum', 'paper', 'glass'];
    const DEMO_ACCEPTED  = ['plastic', 'aluminum', 'paper'];

    protected AiService $ai;

    public function __construct(AiService $ai)
    {
        $this->ai = $ai;
    }

    // Step 1: Check bin status for selected material
    public function checkBin(Request $request): JsonResponse
    {
        $request->validate([
            'session_code'    => 'required|string',
            'material_selected' => 'required|in:aluminum,plastic,glass,paper',
        ]);

        $session = $this->getActiveSession($request);
        if (!$session) return $this->sessionError();

        $machine  = $session->machine;
        $material = $request->material_selected;
        $level    = $machine->{$material . '_level'};

        if ($level >= self::BIN_FULL_THRESHOLD) {
            return response()->json([
                'success'    => false,
                'bin_full'   => true,
                'message'    => __('messages.bin_full', ['material' => __('messages.materials.' . $material)]),
                'bin_level'  => $level,
            ]);
        }

        return response()->json([
            'success'   => true,
            'bin_full'  => false,
            'bin_level' => $level,
            'message'   => __('messages.bin_has_space'),
        ]);
    }

    // Step 2: Open lid
    public function openLid(Request $request): JsonResponse
    {
        $request->validate(['session_code' => 'required|string']);
        $session = $this->getActiveSession($request);
        if (!$session) return $this->sessionError();

        // Simulate lid opening delay (in real hardware, trigger GPIO)
        return response()->json([
            'success' => true,
            'message' => __('messages.lid_opening'),
            'step'    => 'lid_opening',
        ]);
    }

    // Step 3: Item inserted (ready to accept)
    public function insertItem(Request $request): JsonResponse
    {
        $request->validate([
            'session_code'      => 'required|string',
            'material_selected' => 'required|in:aluminum,plastic,glass,paper',
        ]);

        $session = $this->getActiveSession($request);
        if (!$session) return $this->sessionError();

        return response()->json([
            'success'  => true,
            'message'  => __('messages.item_received'),
            'step'     => 'item_inserted',
            'material' => $request->material_selected,
        ]);
    }

    // Step 4: Conveyor running
    public function processConveyor(Request $request): JsonResponse
    {
        $request->validate(['session_code' => 'required|string']);
        $session = $this->getActiveSession($request);
        if (!$session) return $this->sessionError();

        return response()->json([
            'success' => true,
            'message' => __('messages.conveyor_running'),
            'step'    => 'conveyor',
        ]);
    }

    // Step 5: Capture image
    public function captureImage(Request $request): JsonResponse
    {
        $request->validate([
            'session_code' => 'required|string',
            'image'        => 'nullable|file|image|mimes:jpg,jpeg,png|max:5120',
        ]);
        // Allocate identity while active, before camera HTTP can race a phone end.
        // Current reads use the shared user -> session -> item lock order.
        $allocation = DB::transaction(function () use ($request): SessionItem|JsonResponse {
            \App\Support\OpsPause::assertOpen();
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $session = RecyclingSession::where('session_code', $request->session_code)
                ->where('user_id', $request->user()->id)->lockForUpdate()->first();
            if (!$session || !$this->audienceAllows($request, $session)) return $this->sessionError();

            $this->requireMachineKey($request, $session);
            if ($session->status !== 'active') {
                return response()->json([
                    'success' => false, 'code' => 'session_not_active',
                    'message' => __('messages.session_not_active'),
                ], 400);
            }
            if (!$session->is_demo && $request->hasFile('image')) {
                return response()->json([
                    'success' => false, 'code' => 'image_upload_not_allowed',
                    'message' => __('messages.image_upload_not_allowed'),
                ], 422);
            }

            return $session->items()->create([
                'machine_id' => $session->machine_id, 'user_id' => $session->user_id,
                'status' => SessionItem::CAPTURED,
            ]);
        }, 3);
        if ($allocation instanceof JsonResponse) return $allocation;

        // Demo uploads stay local; demo sessions never trigger a hardware capture.
        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('captures', 'public');
        } elseif (!$allocation->session->is_demo) {
            $imagePath = $this->ai->capture();
        }
        DB::transaction(function () use ($allocation, $imagePath) {
            \App\Support\OpsPause::assertOpen();
            User::whereKey($allocation->user_id)->lockForUpdate()->firstOrFail();
            RecyclingSession::whereKey($allocation->session_id)->lockForUpdate()->firstOrFail();
            SessionItem::whereKey($allocation->id)->lockForUpdate()->firstOrFail()->update(['image_path' => $imagePath]);
        }, 3);

        return response()->json([
            'success'    => true,
            'message'    => __('messages.image_captured'),
            'step'       => 'image_captured',
            'item_id'    => $allocation->id,
            'image_path' => $imagePath,
        ]);
    }

    // Step 6: AI Classification
    public function classify(Request $request): JsonResponse
    {
        $request->validate([
            'session_code'      => 'required|string',
            // Demo kiosk only: the item the visitor picked. Real sessions ignore it.
            'demo_material'     => 'nullable|string|in:' . implode(',', self::DEMO_MATERIALS),
        ]);

        $session  = $this->getSessionForItemInFlight($request);
        if (!$session) return $this->sessionError();

        $snapshot = $this->withLockedItem($request, function ($session, $item) {
            if (in_array($item->status, [SessionItem::CLASSIFIED, SessionItem::REJECTED], true)) {
                return $this->classificationResponse($item);
            }
            if ($item->status !== SessionItem::CAPTURED) return $this->itemStateError();
            return ['item' => $item, 'demo' => $session->is_demo];
        });
        if ($snapshot instanceof JsonResponse) return $snapshot;

        // Use only the capture bound to this item. Demo classification is local;
        // AiService::classify(null) simulates without calling the machine.
        $item = $snapshot['item'];
        $demo = $snapshot['demo'];
        $demoChoice = $demo ? $request->input('demo_material') : null;
        // A demo item is the visitor's pick with a simulated confidence; it never earns real points.
        $aiResult = $demoChoice
            ? ['material' => $demoChoice, 'confidence' => mt_rand(880, 980) / 1000, 'mock' => true]
            : $this->ai->classify($demo ? null : $item->image_path);
        $material = $aiResult['material'] ?? 'unknown';
        $reason = null;
        if (!$demo && ($aiResult['mock'] ?? false)) {
            $reason = 'ai_unavailable';
        } elseif (in_array($material, ['unknown', 'reject', ''], true)) {
            $reason = 'not_recognised';
        } else {
            // The demo machine shows what the real kiosk does with glass: recognised, not taken.
            $acceptedMaterials = $demo ? self::DEMO_ACCEPTED : ['aluminum', 'plastic', 'glass', 'paper'];
            if (!$demo) {
                $state = $this->ai->state();
                if (($state['status'] ?? null) === 404) {
                    // Only the legacy 4-bin service lacks /state.
                } elseif (($state['status'] ?? null) === 200 && ($state['body']['profile'] ?? null) === '2bin') {
                    $acceptedMaterials = ['aluminum', 'plastic'];
                } else {
                    $reason = 'ai_unavailable';
                }
            }
            if ($reason === null && !in_array($material, $acceptedMaterials, true)) $reason = 'not_supported';
        }

        return $this->withLockedItem($request, function ($session, $item) use ($aiResult, $material, $reason) {
            // Another request may have finished while AI HTTP was in flight.
            // Persist one winner and one detection log; never overwrite it.
            if (in_array($item->status, [SessionItem::CLASSIFIED, SessionItem::REJECTED], true)) {
                return $this->classificationResponse($item);
            }
            if ($item->status !== SessionItem::CAPTURED) return $this->itemStateError();
            $item->update([
                'material' => $material, 'confidence' => $aiResult['confidence'] ?? 0,
                'is_mock' => (bool) ($aiResult['mock'] ?? false),
                'status' => $reason === null ? SessionItem::CLASSIFIED : SessionItem::REJECTED,
                'reject_reason' => $reason,
            ]);
            DetectionLog::create([
                'image_path' => $item->image_path, 'ai_detected_type' => $item->material,
                'ai_confidence' => $item->confidence, 'is_mock' => $item->is_mock,
                'is_guest' => $session->user_id === User::where('email', User::GUEST_EMAIL)->value('id'), 'session_id' => $session->id,
                'user_id' => $session->user_id, 'machine_id' => $session->machine_id,
            ]);
            return $this->classificationResponse($item);
        });
    }

    // Step 7: Weigh item
    public function weigh(Request $request, \App\Services\RewardConfigService $rewardConfig): JsonResponse
    {
        $request->validate([
            'session_code'      => 'required|string',
        ]);

        $session  = $this->getSessionForItemInFlight($request);
        if (!$session) return $this->sessionError();

        return $this->withLockedItem($request, function ($session, $item) use ($rewardConfig) {
            if ($item->status !== SessionItem::CLASSIFIED
                || !in_array($item->material, ['aluminum', 'plastic', 'glass', 'paper'], true)) {
                return $this->itemStateError();
            }
            if ($item->quoted_points === null) {
                $item->update(['quoted_points' => $rewardConfig->pointsFor($item->material)]);
            }
            // No physical scale: retained solely for legacy bin-level tracking.
            $weightGrams = match ($item->material) {
                'aluminum', 'plastic' => rand(9, 49),
                'glass', 'paper' => rand(50, 500),
            };
            // Weight is only an estimate for legacy bin tracking. Cache it per
            // item; credit authority remains the durable classification/quote.
            Cache::put("rvm:item_weight:{$item->id}", $weightGrams, now()->addMinutes(15));
            return response()->json([
                'success' => true, 'item_id' => $item->id, 'quoted_points' => $item->quoted_points,
                'weight_grams' => $weightGrams, 'points_earned' => $item->quoted_points,
                'material' => $item->material, 'message' => __('messages.item_quoted'), 'step' => 'weighed',
            ]);
        });
    }

    // Step 8: Complete only the server's durable item, once.
    public function complete(Request $request, \App\Services\ItemCreditService $credits): JsonResponse
    {
        $request->validate([
            'session_code' => 'required|string',
            'idempotency_key' => 'nullable|string|max:64',
        ]);
        $session = $this->getSessionForItemInFlight($request);
        if (!$session) return $this->sessionError();
        $request->validate(['item_id' => 'required|integer|min:1']);
        return response()->json($credits->credit($session, (int) $request->item_id,
            (new RealMachineGate)->machineFor($request)));
    }

    // Step 8b: Reject item (invalid material)
    public function reject(Request $request): JsonResponse
    {
        $request->validate([
            'session_code'      => 'required|string',
        ]);

        $session = $this->getSessionForItemInFlight($request);
        if (!$session) return $this->sessionError();

        $result = $this->withLockedItem($request, function ($session, $item, $user) {
            if (!in_array($item->status, [SessionItem::CAPTURED, SessionItem::CLASSIFIED, SessionItem::REJECTED], true)) {
                return $this->itemStateError();
            }
            $transaction = Transaction::where('item_id', $item->id)->lockForUpdate()->first();
            $created = $transaction === null;
            if ($created) {
                $item->update(['status' => SessionItem::REJECTED]);
                $transaction = Transaction::create([
                    'item_id' => $item->id, 'session_id' => $session->id,
                    'user_id' => $session->user_id, 'machine_id' => $session->machine_id,
                    'material_selected' => $item->material ?? 'unknown',
                    'ai_detected_type' => $item->material, 'ai_confidence' => $item->confidence,
                    'image_path' => $item->image_path, 'is_valid' => 0,
                    'weight_grams' => 0, 'points_earned' => 0, 'points_deducted' => 0,
                ]);
                if ($session->status !== 'active') {
                    $session->refreshTotalsFromTransactions((int) $user->total_points);
                }
            }
            return ['transaction' => $transaction, 'points' => (int) $user->total_points, 'sort' => $created && !$session->is_demo];
        });
        if ($result instanceof JsonResponse) return $result;
        $transaction = $result['transaction'];
        Cache::forget("rvm:item_weight:{$transaction->item_id}");

        // External actuation is outside the retried transaction, once per reject.
        if ($result['sort']) {
            $this->ai->sort('reject');
        }

        return response()->json([
            'success'          => false,
            'message'          => __('messages.item_rejected'),
            'transaction_id'   => $transaction->id,
            'item_id'          => $transaction->item_id,
            'points_deducted'  => 0,
            'total_points'     => $result['points'],
            'material_selected'=> $transaction->material_selected,
            'ai_detected'      => $transaction->ai_detected_type,
            'step'             => 'rejected',
        ]);
    }

    // Guest camera/classification use exactly the same durable item pipeline.
    public function hardwareCapture(Request $request): JsonResponse
    {
        if (!$this->bindGuestRequest($request)) return $this->sessionError();
        return $this->captureImage($request);
    }

    public function hardwareClassify(Request $request): JsonResponse
    {
        if (!$this->bindGuestRequest($request)) return $this->sessionError();
        $response = $this->classify($request);
        $data = $response->getData(true);
        if ($response->isSuccessful()) {
            if ($data['accepted'] ?? false) {
                $quote = $this->weigh($request, app(\App\Services\RewardConfigService::class));
                if (!$quote->isSuccessful()) return $quote;
                $data += array_intersect_key($quote->getData(true), array_flip(['quoted_points', 'weight_grams']));
            }
            $data['carbon_saved'] = ($data['accepted'] ?? false)
                ? \App\Services\CarbonService::forMaterial($data['material']) : 0.0;
            $response->setData($data);
        }
        return $response;
    }

    public function hardwareSort(Request $request): JsonResponse
    {
        $request->validate(['material' => 'nullable|string']);
        $this->ai->sort($request->material ?? 'reject');

        return response()->json(['success' => true]);
    }

    // 2-bin compactor (DSME machine) — thin proxies to ai_service/machine_api.py.
    // Public like hardwareSort, since the kiosk's guest flow needs them too.
    public function hardwareState(Request $request, CompactorSettingsService $compactor): JsonResponse
    {
        $request->validate(['job' => 'nullable|string|max:64']);
        $result = $this->ai->state($request->query('job'));
        if ($request->query('job') && $request->attributes->get('machine')) {
            $items = SessionItem::where('machine_id', $request->attributes->get('machine')->id)
                ->where('deposit_job_id', $request->query('job'))
                ->whereIn('status', [SessionItem::DEPOSIT_PENDING, SessionItem::NEEDS_CHECK])->get();
            foreach ($items as $item) {
                try {
                    app(\App\Services\DepositVerifier::class)->recordState($item, $request->query('job'), $result);
                } catch (\App\Exceptions\PausedForMaintenance) {
                    // Paused: the state poll still answers; the outcome is recorded after resume.
                }
            }
        }

        // Only ai_service_4bin answers 404 here (it has no /state route), so
        // only that means "use the old /hardware/sort flow". Anything else —
        // unreachable, restarting, 401/500 — is "unavailable": falling back to
        // legacy there would award points without the flap ever opening.
        if ($result !== null && $result['status'] === 404) {
            return response()->json(['profile' => 'legacy']);
        }
        if ($result === null || $result['status'] !== 200) {
            return response()->json(['profile' => 'unavailable']);
        }

        $body = $result['body'];
        // The kiosk's per-session maximum per material (admin setting).
        if (($body['profile'] ?? null) === '2bin') {
            $body['limits'] = array_intersect_key($compactor->load(), array_flip(CompactorSettingsService::MATERIALS));
        }
        return response()->json($body);
    }

    public function hardwareDeposit(Request $request, CompactorSettingsService $compactor): JsonResponse
    {
        // A partial identity must never fall through to the maintenance proxy.
        if ($request->exists('session_code') || $request->exists('item_id')) {
            $request->validate([
                'session_code' => 'required|string', 'item_id' => 'required|integer|min:1',
                'allow_flush' => 'required|boolean',
            ]);
            // The physical machine authorises both member and guest deposits.
            // Re-read under locks before making any lifecycle decision (TiDB).
            $ownerId = RecyclingSession::where('session_code', $request->session_code)->value('user_id');
            if ($ownerId === null) return $this->sessionError();
            $reservation = DB::transaction(function () use ($request, $ownerId) {
                \App\Support\OpsPause::assertOpen();
                User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
                $session = RecyclingSession::where('session_code', $request->session_code)
                    ->where('user_id', $ownerId)->lockForUpdate()->first();
                if (!$session) return $this->sessionError();
                $this->requireMachineKey($request, $session);
                if ($session->status !== 'active'
                    && !(in_array($session->status, ['completed', 'expired'], true)
                        && $session->ended_at?->gte(now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS)))) {
                    return $this->sessionError();
                }
                $item = $session->items()->whereKey($request->item_id)
                    ->where('user_id', $ownerId)->where('machine_id', $session->machine_id)
                    ->lockForUpdate()->first();
                if (!$item) {
                    return response()->json(['success' => false, 'code' => 'item_not_found',
                        'message' => __('messages.item_not_found')], 404);
                }
                if ($item->deposit_reserved_at !== null || in_array($item->status,
                    [SessionItem::DEPOSIT_PENDING, SessionItem::DROPPED, SessionItem::NEEDS_CHECK, SessionItem::CREDITED], true)) {
                    return response()->json(['success' => false, 'code' => 'deposit_already_started',
                        'message' => __('messages.deposit_already_started')], 409);
                }
                if ($item->status !== SessionItem::CLASSIFIED) return $this->itemStateError();
                if ($session->is_demo) {
                    return response()->json(['item_id' => $item->id, 'simulated' => true,
                        'status' => $item->status]);
                }
                if ($item->is_mock || !in_array($item->material, CompactorSettingsService::MATERIALS, true)) {
                    return $this->itemStateError();
                }
                $item->update(['status' => SessionItem::DEPOSIT_PENDING, 'deposit_reserved_at' => now()]);
                return $item;
            }, 3);
            if ($reservation instanceof JsonResponse) return $reservation;

            // Never put this side effect in a retried transaction, or retry it
            // after an uncertain response: the physical drop may have happened.
            $result = $this->ai->deposit($reservation->material, $request->boolean('allow_flush'),
                $compactor->capacityFor($reservation->material));
            $jobId = $result['body']['job_id'] ?? null;
            $validJob = is_string($jobId) && trim($jobId) !== '' && strlen($jobId) <= 64;
            $accepted = $validJob && ($result['status'] ?? null) === 200
                && ($result['body']['accepted'] ?? null) === true;
            $status = DB::transaction(function () use ($reservation, $jobId, $validJob, $accepted) {
                \App\Support\OpsPause::assertOpen();
                User::whereKey($reservation->user_id)->lockForUpdate()->firstOrFail();
                RecyclingSession::whereKey($reservation->session_id)->lockForUpdate()->firstOrFail();
                $item = SessionItem::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
                $changes = [];
                // Keep late job evidence even if a verifier/operator has already
                // marked the reserved attempt uncertain; never reopen it.
                if ($validJob && $item->deposit_job_id === null) $changes['deposit_job_id'] = $jobId;
                if ($item->status === SessionItem::DEPOSIT_PENDING) {
                    $changes['status'] = $accepted ? SessionItem::DEPOSIT_PENDING : SessionItem::NEEDS_CHECK;
                }
                if ($changes) $item->update($changes);
                return $item->status;
            }, 3);
            if (!$accepted || $status === SessionItem::NEEDS_CHECK) {
                return response()->json(['success' => false, 'error' => 'machine_unavailable',
                    'item_id' => $reservation->id, 'status' => $status,
                    'message' => __('messages.deposit_needs_check')], 503);
            }
            return response()->json(array_merge($result['body'], ['item_id' => $reservation->id, 'status' => $status]));
        }

        $request->validate([
            'material'    => 'required|string|max:32',
            'allow_flush' => 'required|boolean',
        ]);

        // The machine empties the chamber before an item past the admin's maximum.
        return $this->machineResponse($this->ai->deposit(
            $request->material, $request->boolean('allow_flush'), $compactor->capacityFor($request->material)
        ));
    }

    public function hardwareFlush(): JsonResponse
    {
        return $this->machineResponse($this->ai->flush());
    }

    public function hardwareFlapCheck(): JsonResponse
    {
        return $this->machineResponse($this->ai->flapCheck());
    }

    // Only 200/400 are real answers from the machine. Anything else (401 key
    // mismatch, 404, 500) becomes 503: a 401 must never reach the browser,
    // where services/api.js treats it as "logged out".
    private function machineResponse(?array $result): JsonResponse
    {
        if ($result === null || !in_array($result['status'], [200, 400], true)) {
            return response()->json(['success' => false, 'error' => 'machine_unavailable'], 503);
        }

        return response()->json($result['body'], $result['status']);
    }

    // Step: start a real recycling_sessions row for a "Continue as Guest" kiosk
    // session, tied to the shared \App\Models\User::guest() placeholder account
    // instead of a real logged-in user — see that model's docblock for why. This
    // is what lets guest activity show up in the admin dashboard's stats/charts
    // (they all query recycling_sessions/transactions), which previously never
    // saw guests at all since the old guest flow was pure client-side simulation.
    public function guestSessionStart(Request $request): JsonResponse
    {
        $request->validate(['machine_id' => 'required|exists:rvm_machines,id,machine_type,rvm']);

        $machine = RvmMachine::find($request->machine_id);
        if (!$machine->is_demo) {
            $this->requireMachineKey($request, new RecyclingSession(['machine_id' => $machine->id]));
        }
        if ($machine->status !== 'active') {
            return response()->json(['success' => false, 'message' => __('messages.machine_not_active')], 400);
        }
        return DB::transaction(function () use ($machine, $request) {
            \App\Support\OpsPause::assertOpen();
            $guest = User::guest();
            $guest = User::whereKey($guest->id)->lockForUpdate()->firstOrFail();
            $machine = RvmMachine::rvmOnly()->whereKey($machine->id)->lockForUpdate()->firstOrFail();
            // Class/status may have changed while admission waited. A newly
            // real machine needs its key even if the initial read was demo.
            if (!$machine->is_demo) $this->requireMachineKey($request, new RecyclingSession(['machine_id' => $machine->id]));
            if ($machine->status !== 'active') {
                return response()->json(['success' => false, 'message' => __('messages.machine_not_active')], 400);
            }

            // Unlike a real user, the guest placeholder is shared by every
            // concurrent guest on the kiosk — "one active session per user" would
            // incorrectly serialize unrelated guests, so that check (present in
            // SessionController::start) is deliberately skipped here.
            $session = RecyclingSession::create([
                'session_code'  => 'GUEST-' . strtoupper(\Illuminate\Support\Str::random(12)),
                'user_id'       => $guest->id,
                'machine_id'    => $machine->id,
                'status'        => 'active',
                'start_points'  => $guest->total_points,
                'end_points'    => $guest->total_points,
                'points_earned' => 0,
                'total_items'   => 0,
                'started_at'    => now(),
            ]);

            return response()->json(['success' => true, 'session_code' => $session->session_code]);
        }, 3);
    }

    // Guests have no separate weigh screen; quote the stored classification
    // once, then let the shared credit service verify proof and save a receipt.
    public function guestSessionComplete(Request $request, \App\Services\RewardConfigService $rewardConfig): JsonResponse
    {
        if (!$this->bindGuestRequest($request)) return $this->sessionError();
        $prepared = $this->withLockedItem($request, function ($session, $item) use ($rewardConfig) {
            if ($item->status === SessionItem::CLASSIFIED && $item->quoted_points === null
                && in_array($item->material, ['aluminum', 'plastic', 'glass', 'paper'], true)) {
                $item->update(['quoted_points' => $rewardConfig->pointsFor($item->material)]);
            }
            return $item->status;
        });
        if ($prepared instanceof JsonResponse) return $prepared;
        if ($prepared === SessionItem::REJECTED) {
            $response = $this->reject($request);
            if ($response->isSuccessful()) {
                $response->setData($response->getData(true) + ['status' => SessionItem::REJECTED,
                    'credited_points' => 0, 'simulated_points' => 0, 'points_earned' => 0, 'carbon_saved' => 0.0]);
            }
            return $response;
        }
        return $this->complete($request, app(\App\Services\ItemCreditService::class));
    }

    // Step: close out a guest session's recycling_sessions row (mirrors
    // SessionController::end, minus updating any real user's total_points -
    // the guest placeholder's running total was already kept current per-item
    // in guestSessionComplete above).
    public function guestSessionEnd(Request $request): JsonResponse
    {
        if (!$this->bindGuestRequest($request)) return $this->sessionError();
        return DB::transaction(function () use ($request) {
            $guest = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $session = RecyclingSession::where('session_code', $request->session_code)
                ->where('user_id', $guest->id)->where('status', 'active')->lockForUpdate()->first();
            if (!$session) return $this->sessionError();
            $this->requireMachineKey($request, $session);
            $txns = $session->transactions()->lockForUpdate()->get();
            $session->update(['status' => 'completed', 'ended_at' => now(),
                'total_items' => $txns->where('is_valid', true)->count(),
                'points_earned' => $txns->where('is_valid', true)->sum('points_earned')
                    - $txns->where('is_valid', false)->sum('points_deducted'),
                'end_points' => $guest->total_points]);
            return response()->json([
                'success' => true,
                'session' => [
                    'session_code'  => $session->session_code,
                    'points_earned' => $session->points_earned,
                    'total_items'   => $session->total_items,
                ],
            ]);
        }, 3);
    }

    // Helpers
    private function bindGuestRequest(Request $request): bool
    {
        $request->validate(['session_code' => 'required|string']);
        $machine = (new RealMachineGate)->machineFor($request);
        $guest = User::guest();
        $session = RecyclingSession::where('session_code', $request->session_code)
            ->where('user_id', $guest->id)
            ->when($machine, fn ($q) => $q->where('machine_id', $machine->id),
                fn ($q) => $q->where('is_demo', true))->first();
        if (!$session) return false;
        $request->setUserResolver(fn () => $guest);
        // Bound to the kiosk's own machine (or the demo booth): not a phone.
        $request->attributes->set('guest_kiosk', true);
        return true;
    }

    private function audienceAllows(Request $request, RecyclingSession $session): bool
    {
        return $request->attributes->get('guest_kiosk') === true || MachineAudience::visible($session, $request);
    }

    // Callers gate the session before validating item_id, retaining a uniform
    // refusal for every real item operation without a matching machine key.
    private function withLockedItem(Request $request, callable $action): mixed
    {
        $request->validate(['item_id' => 'required|integer|min:1']);
        return DB::transaction(function () use ($request, $action) {
            \App\Support\OpsPause::assertOpen();
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $session = RecyclingSession::where('session_code', $request->session_code)
                ->where('user_id', $user->id)->lockForUpdate()->first();
            if (!$session) return $this->sessionError();
            $this->requireMachineKey($request, $session);
            if ($session->status !== 'active'
                && !(in_array($session->status, ['completed', 'expired'], true)
                    && $session->ended_at?->gte(now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS)))) {
                return $this->sessionError();
            }
            $item = $session->items()->whereKey($request->item_id)
                ->where('machine_id', $session->machine_id)->where('user_id', $user->id)
                ->lockForUpdate()->first();
            if (!$item) {
                return response()->json(['success' => false, 'code' => 'item_not_found',
                    'message' => __('messages.item_not_found')], 404);
            }
            return $action($session, $item, $user);
        }, 3);
    }

    private function itemStateError(): JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'item_state_conflict',
            'message' => __('messages.item_state_conflict')], 409);
    }

    private function classificationResponse(SessionItem $item): JsonResponse
    {
        $accepted = $item->status === SessionItem::CLASSIFIED;
        return response()->json([
            'success' => true, 'item_id' => $item->id, 'material' => $item->material,
            'confidence' => (float) $item->confidence, 'accepted' => $accepted, 'reason' => $item->reject_reason,
            // Compatibility aliases until the Task 8 client rollout. All derive
            // from persisted evidence; client selection never influences them.
            'is_valid' => $accepted, 'material_selected' => $item->material,
            'ai_detected' => $item->material, 'mock' => $item->is_mock,
            'message' => $accepted ? __('messages.item_classified')
                : __('messages.' . ($item->reject_reason ?? 'item_rejected')),
            'step' => 'validated',
        ]);
    }

    // Item-start endpoints: the session must be active right now.
    private function getActiveSession(Request $request): ?RecyclingSession
    {
        $session = RecyclingSession::with('machine')
            ->where('session_code', $request->session_code)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();
        // A normal phone never drives a hidden (demo/quarantine) session; kiosk tokens may.
        return $session && $this->audienceAllows($request, $session) ? $session : null;
    }

    // Item-continuation endpoints (classify, weigh, complete, reject): active, or
    // ended within the grace window so an item already in flight can finish.
    private function getSessionForItemInFlight(Request $request): ?RecyclingSession
    {
        $session = RecyclingSession::with('machine')
            ->where('session_code', $request->session_code)
            ->where('user_id', $request->user()->id)
            ->where(function ($q) {
                $q->where('status', 'active')
                  ->orWhere(function ($q) {
                      $q->whereIn('status', ['completed', 'expired'])
                        ->where('ended_at', '>=', now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS));
                  });
            })
            ->first();
        if ($session && !$this->audienceAllows($request, $session)) return null;
        if ($session) $this->requireMachineKey($request, $session);
        return $session;
    }

    private function requireMachineKey(Request $request, RecyclingSession $session): void
    {
        if (!(new RealMachineGate)->allows($request, $session)) {
            throw new HttpResponseException(response()->json([
                'success' => false, 'code' => 'machine_key_required',
                'message' => __('messages.machine_key_required'),
            ], 403));
        }
    }

    private function sessionError(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => __('messages.active_session_not_found')], 404);
    }
}
