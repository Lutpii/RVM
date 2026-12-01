<?php

namespace App\Services;

use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DemoRoleFlag;
use App\Support\RecordClass;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ItemCreditService
{
    public function __construct(private AiService $ai, private DepositVerifier $verifier,
        private CompactorSettingsService $settings, private DemoWallet $wallet)
    {
    }

    public function credit(RecyclingSession $s, int $itemId, ?RvmMachine $machine): array
    {
        // A short current read decides whether any machine request is needed.
        // Credited retries never ask a restarted machine to prove the drop again.
        $snapshot = $this->withLockedItem($s, $itemId, $machine, function ($session, $item, $user) {
            if ($item->status === SessionItem::CREDITED) return $this->receipt($item, $user);
            $this->requireCreditableEvidence($session, $item);
            return ['session' => $session, 'item' => $item];
        });
        if (isset($snapshot['item_id'])) return $snapshot;

        $item = $snapshot['item'];
        $legacy = false;
        if (!$snapshot['session']->is_demo) {
            if ($item->status === SessionItem::DEPOSIT_PENDING) {
                $this->verifier->verify($item);
            } elseif ($item->status === SessionItem::CLASSIFIED) {
                // Only a real 404 identifies the legacy service. A timeout or
                // any other response must not bypass the 2-bin drop requirement.
                $state = $this->ai->state();
                $legacy = ($state['status'] ?? null) === 404;
            }
        }

        $result = $this->withLockedItem($s, $itemId, $machine, function ($session, $item, $user) use ($legacy) {
            if ($item->status === SessionItem::CREDITED) {
                return $this->receipt($item, $user);
            }
            $this->requireCreditableEvidence($session, $item);
            // The session's currency snapshot decides the wallet; the locked owner must
            // still match it, so a completion admitted before a role change never pays.
            $currency = $session->creditCurrency();
            $hold = null;
            if (($currency === 'real' && $user->isDemo()) || ($currency === 'demo' && !$user->isDemo())) {
                $hold = 'owner_class_changed';
            } elseif ($currency !== 'none') {
                // Known demo evidence, manifests and annotations outrank the snapshot:
                // a real wallet needs a real record, a DEMO wallet a demo record.
                $class = RecordClass::ofSession($session);
                if (($currency === 'real' && $class !== 'real') || ($currency === 'demo' && $class !== 'demo')) {
                    $hold = 'record_class_conflict';
                }
            }
            if ($hold !== null) {
                $item->update(['status' => SessionItem::NEEDS_CHECK, 'reject_reason' => $hold]);
                return ['needs_check' => true];
            }
            if ($currency === 'demo' && !DemoRoleFlag::allows($user)) $this->refuse('demo_role_disabled', 403);
            $sort = false;
            if (!$session->is_demo) {
                if ($item->status === SessionItem::DEPOSIT_PENDING) $this->refuse('deposit_pending');
                if ($item->status === SessionItem::DROPPED) {
                    if (!$item->dropped_at || !$item->deposit_job_id
                        || !in_array($item->material, CompactorSettingsService::MATERIALS, true)) {
                        $this->refuse('item_state_conflict');
                    }
                } elseif ($item->status !== SessionItem::CLASSIFIED || !$legacy) {
                    $this->refuse('item_deposit_required');
                } else {
                    $sort = true;
                }
            }

            $limitReached = false;
            if (!$session->is_demo) {
                $capacity = $this->settings->capacityFor($item->material);
                if ($capacity !== null) {
                    // The session lock serializes different items too; current
                    // rows see a peer commit after a TiDB snapshot/lock wait.
                    $credited = $session->items()->where('material', $item->material)
                        ->where('status', SessionItem::CREDITED)->whereNull('reject_reason')
                        ->lockForUpdate()->get(['id'])->count();
                    $limitReached = $credited >= $capacity;
                }
            }
            $points = $currency !== 'real' || $limitReached ? 0 : $item->quoted_points;
            $demoPoints = $currency === 'demo' ? $item->quoted_points : 0;
            $simulated = $session->is_demo ? $item->quoted_points : 0;
            // A missing server estimate is unknown (0), never another item's
            // weight. Neither the estimate nor the cache authorizes points.
            $weight = (int) Cache::get("rvm:item_weight:{$item->id}", 0);
            $tx = Transaction::create([
                'item_id' => $item->id, 'session_id' => $session->id,
                'user_id' => $user->id, 'machine_id' => $session->machine_id,
                'material_selected' => $item->material, 'ai_detected_type' => $item->material,
                'ai_confidence' => $item->confidence, 'image_path' => $item->image_path,
                'is_valid' => 1, 'weight_grams' => $weight, 'points_earned' => $points, 'points_deducted' => 0,
            ]);
            // The session's persisted demo flag survives later machine edits.
            $tx->forceFill(['is_demo' => $session->is_demo, 'demo_points_earned' => $demoPoints])->save();
            if ($demoPoints > 0) {
                // Same transaction and owner lock; the event key makes a replay a no-op.
                $this->wallet->credit($user, $demoPoints, "item:{$item->id}", 'session_item', $item->id);
                $user->refresh();
            }
            if ($points > 0) {
                $user->increment('total_points', $points);
                PointsHistory::create([
                    'user_id' => $user->id, 'transaction_id' => $tx->id, 'session_id' => $session->id,
                    'points_change' => $points, 'balance_after' => $user->total_points,
                    'type' => 'earned', 'description' => "Recycled {$weight}g of {$item->material}",
                ]);
            }
            if (!$session->is_demo) {
                $bin = RvmMachine::whereKey($session->machine_id)->lockForUpdate()->firstOrFail();
                $field = $item->material . '_level';
                $bin->update([$field => min(100, $bin->$field + (int) ($weight / 50))]);
            }
            $item->update(['status' => SessionItem::CREDITED, 'credited_points' => $points,
                'simulated_points' => $simulated, 'credited_at' => now(),
                'reject_reason' => $limitReached ? 'session_limit_reached' : null]);

            // Do not use a plain aggregate/snapshot to overwrite a concurrent
            // end-session receipt or the user's current spendable balance.
            $txns = $session->transactions()->lockForUpdate()->get();
            $session->update([
                'total_items' => $txns->where('is_valid', true)->count(),
                'points_earned' => $txns->where('is_valid', true)->sum('points_earned')
                    - $txns->where('is_valid', false)->sum('points_deducted'),
                'end_points' => $user->total_points,
            ]);
            if ($currency === 'demo') {
                $session->forceFill(['demo_points_earned' => (int) $txns->sum('demo_points_earned'),
                    'demo_end_points' => (int) $user->demo_total_points])->save();
            }
            // Register while this connection's transaction is active. The
            // callback runs after its outermost commit, never in this closure
            // or on a rollback/retry, and a replay registers nothing.
            if ($sort) DB::afterCommit(fn () => $this->ai->sort($item->material));
            return $this->receipt($item, $user, $tx);
        });
        if (isset($result['needs_check'])) $this->refuse('deposit_needs_check');
        return $result;
    }


    private function withLockedItem(RecyclingSession $s, int $itemId, ?RvmMachine $machine, callable $action): array
    {
        return DB::transaction(function () use ($s, $itemId, $machine, $action) {
            \App\Support\OpsPause::assertOpen();
            $user = User::whereKey($s->user_id)->lockForUpdate()->firstOrFail();
            if (!$user->canEarnOrSpend()) $this->refuse('invalid_request', 403);
            $session = RecyclingSession::whereKey($s->id)->where('user_id', $user->id)
                ->where('machine_id', $s->machine_id)->lockForUpdate()->first();
            if (!$session) $this->refuse('active_session_not_found', 404);
            if (!$session->is_demo && $machine?->id !== $session->machine_id) $this->refuse('machine_key_required', 403);
            if ($session->status !== 'active'
                && !(in_array($session->status, ['completed', 'expired'], true)
                    && $session->ended_at?->gte(now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS)))) {
                $this->refuse('active_session_not_found', 404);
            }
            $item = $session->items()->whereKey($itemId)->where('user_id', $user->id)
                ->where('machine_id', $session->machine_id)->lockForUpdate()->first();
            if (!$item) $this->refuse('item_not_found', 404);
            if ($session->status !== 'active' && $item->created_at->gt($session->ended_at)) $this->refuse('item_state_conflict');
            return $action($session, $item, $user);
        }, 3);
    }

    private function requireCreditableEvidence(RecyclingSession $session, SessionItem $item): void
    {
        if ($item->status === SessionItem::NEEDS_CHECK) $this->refuse('deposit_needs_check');
        if (!in_array($item->status, [SessionItem::CLASSIFIED, SessionItem::DEPOSIT_PENDING, SessionItem::DROPPED], true)
            || !in_array($item->material, ['plastic', 'aluminum', 'glass', 'paper'], true)
            || $item->quoted_points === null || $item->quoted_points < 0
            || (!$session->is_demo && $item->is_mock)) {
            $this->refuse('item_state_conflict');
        }
    }

    private function receipt(SessionItem $item, User $user, ?Transaction $tx = null): array
    {
        $tx ??= Transaction::where('item_id', $item->id)->lockForUpdate()->firstOrFail();
        $limitReached = $item->reject_reason === 'session_limit_reached';
        $code = $limitReached ? 'session_limit_reached' : ($tx->is_demo ? 'item_simulated' : 'transaction_completed');
        return [
            'success' => true, 'item_id' => $item->id, 'status' => $item->status,
            'credited_points' => $item->credited_points, 'simulated_points' => $item->simulated_points,
            'limit_reached' => $limitReached, 'total_points' => (int) $user->total_points,
            'credit_currency' => $item->session->creditCurrency(),
            'demo_credited_points' => (int) $tx->demo_points_earned,
            'demo_total_points' => (int) $user->demo_total_points,
            'code' => $code, 'message' => __('messages.' . $code),
            'transaction_id' => $tx->id, 'points_earned' => $item->credited_points,
            'weight_grams' => (int) $tx->weight_grams, 'material' => $tx->material_selected,
            'carbon_saved' => CarbonService::forMaterial($tx->material_selected), 'step' => 'complete',
        ];
    }

    private function refuse(string $code, int $status = 409): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'code' => $code,
            'message' => __('messages.' . $code)], $status));
    }
}
