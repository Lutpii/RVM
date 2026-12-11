<?php

namespace App\Services;

use App\Models\DemoPointsHistory;
use App\Models\PointAdjustmentOperation;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Support\DemoRoleFlag;
use App\Support\OpsPause;
use App\Support\ReportingScope;
use App\Support\AdminAudit;
use App\Support\PointNumbers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The sole writer of DEMO balances. Callers must follow ops -> users -> source locks. */
final class DemoWallet
{
    public function credit(User $owner, int $points, string $eventKey, string $sourceKind, ?int $sourceId): DemoPointsHistory
    {
        return $this->change($owner, $points, 'earned', $eventKey, $sourceKind, $sourceId);
    }

    public function debit(User $owner, int $points, string $eventKey, string $sourceKind, ?int $sourceId): DemoPointsHistory
    {
        return $this->change($owner, $points, 'redeemed', $eventKey, $sourceKind, $sourceId);
    }

    public function refund(User $owner, int $points, string $eventKey, string $sourceKind, int $sourceId): DemoPointsHistory
    {
        // Existing obligations return to the original DEMO wallet even after a role change/pause.
        return $this->change($owner, $points, 'refund', $eventKey, $sourceKind, $sourceId);
    }

    public function zero(User $owner, User $actor, string $reason): ?DemoPointsHistory
    {
        return DB::transaction(function () use ($owner, $actor, $reason) {
            OpsPause::assertOpen();
            [$owner, $actor] = $this->lockAdminAndOwner($owner, $actor);
            $this->validateReason($reason);
            return $this->zeroLocked($owner, $actor, $reason);
        });
    }

    public function adjust(User $owner, User $actor, int $newBalance, string $reason): DemoPointsHistory
    {
        return DB::transaction(function () use ($owner, $actor, $newBalance, $reason) {
            OpsPause::assertOpen();
            [$owner, $actor] = $this->lockAdminAndOwner($owner, $actor);
            $before = $owner->demo_total_points;
            $row = $this->adjustLocked($owner, $actor, $newBalance, $reason, 'admin-adjust:' . Str::uuid());
            $this->audit($actor, 'demo_points_adjusted', $owner, $before, $row, $reason);
            return $row;
        });
    }

    /** Caller holds the barrier and its single ordered actor/owner lock pass. */
    public function adjustLocked(User $owner, User $actor, int $newBalance, string $reason, string $eventKey): DemoPointsHistory
    {
        $this->requireDemo($owner);
        PointNumbers::interactive($newBalance);
        $before = PointNumbers::interactive($owner->demo_total_points);
        $this->validateReason($reason);
        return $this->write($owner, $newBalance - $before, 'adjustment', $eventKey, 'admin_adjustment', $actor->id);
    }

    public function resetAll(User $actor, string $idempotencyKey): array
    {
        PointAdjustment::validateKey($idempotencyKey);
        $idempotencyKey = strtolower($idempotencyKey);
        $hash = PointAdjustment::payloadHash(['reset_all', $actor->id, 'demo', 'all_demo', 'demo_reset']);
        return DB::transaction(function () use ($actor, $idempotencyKey, $hash) {
            OpsPause::assertOpen();
            $replayOnly = PointAdjustment::hasStoredKey($idempotencyKey);
            // Exactly one ascending user-lock pass. A replay never scans owners;
            // operation hash/result are still verified under a current lock below.
            $users = User::query()->where(function ($query) use ($actor, $replayOnly) {
                $query->where('id', $actor->id);
                if (!$replayOnly) $query->orWhere(fn ($owners) => $owners->effectiveRole('demo'));
            })->orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('id', $actor->id);
            $this->requireAdmin($actor);
            if ($previous = PointAdjustment::replay($idempotencyKey, $hash)) return $previous;
            if ($replayOnly) throw new DemoWalletException('point_operation_unresolved', 409);
            $owners = $users->filter(fn (User $user) => $user->isDemo());

            // get(), not COUNT(*): lock current obligation rows after all owner locks.
            $requests = RewardRedemption::query()->cashOut()->whereIn('user_id', $owners->modelKeys())
                ->whereIn('payout_status', ['pending', 'processing']);
            ReportingScope::applyClass($requests, 'reward_redemptions', 'demo');
            $count = $requests->orderBy('id')->lockForUpdate()->get(['reward_redemptions.id'])->count();
            if ($count > 0) throw new DemoWalletException('simulated_cash_outs_open', 422, ['count' => $count]);

            $operation = PointAdjustmentOperation::create(['request_key' => $idempotencyKey, 'payload_hash' => $hash,
                'operation_type' => 'reset_all', 'actor_id' => $actor->id, 'original_actor_id' => $actor->id,
                'currency' => 'demo', 'direction' => 'remove']);
            $reset = 0;
            foreach ($owners as $owner) {
                $before = $owner->demo_total_points;
                $row = $this->zeroLocked($owner, $actor, 'Demo points reset', 'admin-reset:'.$operation->id.':'.$owner->id);
                if (!$row) continue;
                $reset++;
                app(PointNoticeWriter::class)->record('demo_points_history', $row->id, ['user_id' => $owner->id,
                    'original_user_id' => $owner->id, 'currency' => 'demo', 'direction' => 'remove', 'points' => $before,
                    'balance_after' => 0, 'reason_code' => 'demo_reset', 'reason_text' => 'Demo points reset']);
                AdminAudit::record($actor, 'demo_points_reset', 'user', $owner->id, 'Demo points reset', [
                    'before' => ['demo_total_points' => $before], 'after' => ['demo_total_points' => 0],
                    'operation_id' => $operation->id, 'original_user_id' => $owner->id,
                    'target_snapshot' => ['id' => $owner->id, 'name' => $owner->name, 'role' => $owner->effectiveRole()],
                    'ledger_table' => 'demo_points_history', 'ledger_id' => $row->id,
                    'reason_code' => 'demo_reset', 'reason_text' => 'Demo points reset'], ['demoPointsReset', ['name' => $owner->name]]);
            }
            $response = ['success' => true, 'reset_accounts' => $reset, 'message' => __('messages.demo_points_reset_all')];
            AdminAudit::record($actor, 'demo_points_reset_all', 'point_adjustment_operation', $operation->id,
                'All demo points reset', ['operation_id' => $operation->id, 'reset_accounts' => $reset], ['demoPointsResetAll', ['count' => $reset]]);
            $operation->forceFill(['response_json' => $response])->save();
            return $operation->refresh()->response_json;
        }, 3);
    }

    private function change(User $owner, int $points, string $type, string $eventKey, string $sourceKind, ?int $sourceId): DemoPointsHistory
    {
        return DB::transaction(function () use ($owner, $points, $type, $eventKey, $sourceKind, $sourceId) {
            if ($type !== 'refund') OpsPause::assertOpen();
            $owner = User::whereKey($owner->id)->lockForUpdate()->first();
            if (!$owner) throw new DemoWalletException('owner_not_found', 404);
            if ($type !== 'refund') {
                $this->requireDemo($owner);
                if (!DemoRoleFlag::allows($owner)) throw new DemoWalletException('demo_role_disabled', 403);
            }
            if ($points <= 0) throw new DemoWalletException('invalid_points');
            if (trim($eventKey) === '' || strlen($eventKey) > 255 || trim($sourceKind) === ''
                || strlen($sourceKind) > 50 || ($sourceId !== null && $sourceId < 1)) {
                throw new DemoWalletException('invalid_event_identity');
            }
            $delta = $type === 'redeemed' ? -$points : $points;
            $previous = DemoPointsHistory::where('event_key', $eventKey)->lockForUpdate()->first();
            if ($previous) {
                if ($previous->event_key !== $eventKey || $previous->user_id !== $owner->id
                    || $previous->source_kind !== $sourceKind || $previous->source_id !== $sourceId
                    || $previous->type !== $type || $previous->points_change !== $delta) {
                    throw new DemoWalletException('event_key_conflict', 409);
                }
                return $previous;
            }
            return $this->write($owner, $delta, $type, $eventKey, $sourceKind, $sourceId);
        });
    }

    /** Called only with the owner locked, including from resetAll's shared locking pass. */
    private function write(User $owner, int $delta, string $type, string $eventKey, string $sourceKind, ?int $sourceId): DemoPointsHistory
    {
        $before = PointNumbers::interactive($owner->demo_total_points, PHP_INT_MAX);
        if ($delta < 0 && $before < -$delta) throw new DemoWalletException('insufficient_demo_points');
        if ($before < 0 || ($delta > 0 && $before > PHP_INT_MAX - $delta)) {
            throw new DemoWalletException('invalid_points');
        }
        $balance = $before + $delta;
        $row = new DemoPointsHistory();
        $row->forceFill(['user_id' => $owner->id, 'points_change' => $delta, 'balance_after' => $balance,
            'type' => $type, 'event_key' => $eventKey, 'source_kind' => $sourceKind, 'source_id' => $sourceId]);
        try {
            $row->save();
        } catch (QueryException $e) {
            // Another owner's simultaneous use of this globally unique key can never be a replay.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new DemoWalletException('event_key_conflict', 409);
            throw $e;
        }
        $owner->forceFill(['demo_total_points' => $balance])->save();
        return $row;
    }

    private function lockAdminAndOwner(User $owner, User $actor): array
    {
        $users = User::whereKey(array_unique([$owner->id, $actor->id]))->orderBy('id')->lockForUpdate()->get();
        $actor = $users->firstWhere('id', $actor->id);
        $this->requireAdmin($actor);
        $owner = $users->firstWhere('id', $owner->id);
        if (!$owner) throw new DemoWalletException('owner_not_found', 404);
        return [$owner, $actor];
    }

    private function requireAdmin(?User $actor): void
    {
        if (!$actor || !$actor->isAdminRole() || $actor->account_status === 'suspended') {
            throw new DemoWalletException('admin_required', 403);
        }
    }

    private function requireDemo(User $owner): void
    {
        if (!$owner->isDemo()) throw new DemoWalletException('demo_owner_required', 403);
    }

    private function validateReason(string $reason): void
    {
        if (trim($reason) === '') throw new DemoWalletException('invalid_reason');
    }

    public function zeroLocked(User $owner, User $actor, string $reason, ?string $eventKey = null): ?DemoPointsHistory
    {
        $before = PointNumbers::interactive($owner->demo_total_points, PHP_INT_MAX);
        if ($before === 0) return null;
        $row = $this->write($owner, -$before, 'reset', $eventKey ?? 'admin-reset:' . Str::uuid(), 'admin_reset', $actor->id);
        $this->audit($actor, 'demo_points_zeroed', $owner, $before, $row, $reason);
        return $row;
    }

    private function audit(User $actor, string $action, User $owner, int $before, DemoPointsHistory $row, string $reason): void
    {
        DB::table('operational_audit_logs')->insert(['principal' => 'admin:' . $actor->id,
            'actor_id' => $actor->id, 'action' => $action, 'created_at' => now(),
            'details' => json_encode(['user_id' => $owner->id, 'before' => $before, 'after' => $row->balance_after,
                'history_id' => $row->id, 'reason' => $reason], JSON_THROW_ON_ERROR)]);
    }
}
