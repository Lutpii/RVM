<?php

namespace App\Services;

use App\Models\{PointAdjustmentOperation, PointsHistory, User};
use App\Support\{AdminAudit, OpsPause, PointNumbers, PointReasons};
use Illuminate\Support\Facades\{DB, Validator};

final class PointAdjustment
{
    public function adjust(User $admin, User $user, string $currency, string $direction, int $amount,
        ?string $reasonCode, ?string $reasonText, ?string $internalNote, string $idempotencyKey): array
    {
        self::validateKey($idempotencyKey);
        if (!in_array($currency, ['real', 'demo'], true) || !in_array($direction, ['add', 'remove'], true)) throw new DemoWalletException('invalid_points');
        PointNumbers::interactive($amount, $currency === 'real' ? 2147483647 : PointNumbers::SAFE_MAX, true);
        [$reasonCode, $reasonText, $internalNote] = PointReasons::normalize($direction, $reasonCode, $reasonText, $internalNote);
        $idempotencyKey = strtolower($idempotencyKey);
        $hash = self::payloadHash(['adjust', $admin->id, $user->id, $currency, $direction, (string) $amount, $reasonCode, $reasonText, $internalNote]);
        return DB::transaction(function () use ($admin, $user, $currency, $direction, $amount, $reasonCode, $reasonText, $internalNote, $idempotencyKey, $hash) {
            OpsPause::assertOpen();
            $users = User::whereKey(array_unique([$admin->id, $user->id]))->orderBy('id')->lockForUpdate()->get();
            $admin = $users->firstWhere('id', $admin->id);
            self::requireAdmin($admin);
            if ($previous = self::replay($idempotencyKey, $hash)) return $previous;
            $user = $users->firstWhere('id', $user->id);
            if (!$user) throw new DemoWalletException('owner_not_found', 404);
            if (!$user->canEarnOrSpend()) throw new DemoWalletException('role_change_not_allowed');
            if ($user->isDemo() !== ($currency === 'demo')) throw new DemoWalletException($currency === 'demo' ? 'demo_points_for_real' : 'real_points_for_demo');
            $field = $currency === 'demo' ? 'demo_total_points' : 'total_points';
            $before = PointNumbers::interactive($user->$field, $currency === 'real' ? 2147483647 : PointNumbers::SAFE_MAX);
            if ($direction === 'remove' && $amount > $before) throw new DemoWalletException('insufficient_points');
            $limit = $currency === 'real' ? 2147483647 : PointNumbers::SAFE_MAX;
            if ($direction === 'add' && $before > $limit - $amount) throw new DemoWalletException('invalid_points');
            $after = $direction === 'add' ? $before + $amount : $before - $amount;
            $operation = PointAdjustmentOperation::create(['request_key' => $idempotencyKey, 'payload_hash' => $hash,
                'operation_type' => 'adjust', 'actor_id' => $admin->id, 'user_id' => $user->id,
                'original_actor_id' => $admin->id, 'original_user_id' => $user->id, 'currency' => $currency,
                'direction' => $direction, 'amount' => $amount, 'reason_code' => $reasonCode,
                'reason_text' => $reasonText, 'internal_note' => $internalNote]);
            $table = $currency === 'real' ? 'points_history' : 'demo_points_history';
            if ($currency === 'demo') {
                $ledger = app(DemoWallet::class)->adjustLocked($user, $admin, $after, $reasonText ?? $reasonCode ?? 'Admin adjustment', 'admin-adjust:'.$operation->id);
            } else {
                $ledger = PointsHistory::create(['user_id' => $user->id, 'points_change' => $after - $before,
                    'balance_after' => $after, 'type' => $direction === 'add' ? 'earned' : 'deducted',
                    'description' => 'Admin adjustment']);
                $user->forceFill(['total_points' => $after])->save();
            }
            $notice = app(PointNoticeWriter::class)->record($table, $ledger->id, ['user_id' => $user->id,
                'original_user_id' => $user->id, 'currency' => $currency, 'direction' => $direction,
                'points' => $amount, 'balance_after' => $after, 'reason_code' => $reasonCode, 'reason_text' => $reasonText]);
            AdminAudit::record($admin, 'points_adjusted', 'user', $user->id, 'Points adjusted', [
                'before' => [$field => $before], 'after' => [$field => $after], 'operation_id' => $operation->id,
                'original_user_id' => $user->id, 'target_snapshot' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->effectiveRole()],
                'currency' => $currency, 'direction' => $direction, 'amount' => $amount,
                'ledger_table' => $table, 'ledger_id' => $ledger->id, 'reason_code' => $reasonCode,
                'reason_text' => $reasonText, 'internal_note' => $internalNote], ['pointsAdjusted', ['name' => $user->name]]);
            $response = ['success' => true, 'notice' => $notice->toArray(), 'total_points' => PointNumbers::json($user->total_points),
                'demo_total_points' => PointNumbers::json($user->demo_total_points)];
            $operation->forceFill(['ledger_table' => $table, 'ledger_id' => $ledger->id, 'response_json' => $response])->save();
            // MySQL JSON normalizes object-key order. The first reply uses the same
            // stored representation as every replay, including nested notice fields.
            return $operation->refresh()->response_json;
        }, 3);
    }

    public static function validateKey(string $key): void
    {
        Validator::make(['request_key' => $key], ['request_key' => 'required|uuid'])->validate();
    }

    public static function requireAdmin(?User $admin): void
    {
        if (!$admin || !$admin->isAdminRole() || $admin->account_status !== 'active') throw new DemoWalletException('admin_required', 403);
    }

    public static function payloadHash(array $payload): string { return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)); }

    /**
     * Resolve the bulk lock set without locking operation rows before users.
     * The ops barrier is already held and operation keys are never deleted.
     * Our own uncommitted intent is visible locally; a separate autocommit read
     * sees peer commits even when the caller has an older MySQL/TiDB snapshot.
     * This hint NEVER authorizes or returns a replay: replay() does that later.
     */
    public static function hasStoredKey(string $key): bool
    {
        if (PointAdjustmentOperation::where('request_key', $key)->exists()) return true;
        $name = 'point_replay_lookup';
        config(['database.connections.'.$name => DB::connection()->getConfig()]);
        try {
            return DB::connection($name)->table('point_adjustment_operations')->useWritePdo()->where('request_key', $key)->exists();
        } finally {
            DB::purge($name);
            config(['database.connections.'.$name => null]);
        }
    }

    /** Caller already owns its sole, ordered user lock pass. Always a current read. */
    public static function replay(string $key, string $hash): ?array
    {
        $operation = PointAdjustmentOperation::where('request_key', $key)->lockForUpdate()->first();
        if (!$operation) return null;
        if (!hash_equals($operation->payload_hash, $hash)) throw new DemoWalletException('point_adjustment_conflict', 409);
        if ($operation->response_json === null) throw new DemoWalletException('point_operation_unresolved', 409);
        return $operation->response_json;
    }
}
