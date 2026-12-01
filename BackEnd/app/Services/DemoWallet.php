<?php

namespace App\Services;

use App\Models\DemoPointsHistory;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Support\DemoRoleFlag;
use App\Support\OpsPause;
use App\Support\ReportingScope;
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
            $this->requireDemo($owner);
            if ($newBalance < 0) throw new DemoWalletException('invalid_points');
            $this->validateReason($reason);
            $before = $owner->demo_total_points;
            $row = $this->write($owner, $newBalance - $before, 'adjustment',
                'admin-adjust:' . Str::uuid(), 'admin_adjustment', $actor->id);
            $this->audit($actor, 'demo_points_adjusted', $owner, $before, $row, $reason);
            return $row;
        });
    }

    public function resetAll(User $actor): int
    {
        return DB::transaction(function () use ($actor) {
            OpsPause::assertOpen();
            // Actor and every demo owner participate in ONE ascending-id locking pass.
            $users = User::query()->where(function ($query) use ($actor) {
                $query->effectiveRole('demo')->orWhere('id', $actor->id);
            })->orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('id', $actor->id);
            $this->requireAdmin($actor);
            $owners = $users->filter(fn (User $user) => $user->isDemo());

            // get(), not COUNT(*): lock current obligation rows after all owner locks.
            $requests = RewardRedemption::query()->cashOut()->whereIn('user_id', $owners->modelKeys())
                ->whereIn('payout_status', ['pending', 'processing']);
            ReportingScope::applyClass($requests, 'reward_redemptions', 'demo');
            $count = $requests->orderBy('id')->lockForUpdate()->get(['reward_redemptions.id'])->count();
            if ($count > 0) throw new DemoWalletException('simulated_cash_outs_open', 422, ['count' => $count]);

            $reset = 0;
            foreach ($owners as $owner) {
                if ($this->zeroLocked($owner, $actor, 'Reset all demo points')) $reset++;
            }
            return $reset;
        });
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
        $before = $owner->demo_total_points;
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

    private function zeroLocked(User $owner, User $actor, string $reason): ?DemoPointsHistory
    {
        $before = $owner->demo_total_points;
        if ($before === 0) return null;
        $row = $this->write($owner, -$before, 'reset', 'admin-reset:' . Str::uuid(), 'admin_reset', $actor->id);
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
