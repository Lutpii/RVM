<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/** SQL twin of RecordClass. Entity names are persisted table names, never owner roles. */
final class ReportingScope
{
    /** Legacy data=real/demo remains an alias; a blended all view is never admitted. */
    public static function requested(\Illuminate\Http\Request $request): string
    {
        abort_unless($request->user()?->isAdminRole(), 403);
        $input = $request->validate(['scope' => 'sometimes|in:real,demo,quarantine', 'data' => 'sometimes|in:real,demo,quarantine']);
        return $input['scope'] ?? $input['data'] ?? 'real';
    }

    public static function machines(Builder $q, string $scope): Builder
    {
        if (!in_array($scope, ['real', 'demo', 'quarantine'], true)) throw new InvalidArgumentException('Unknown scope');
        return $scope === 'quarantine' ? $q->whereRaw('1 = 0') : $q->where('is_demo', $scope === 'demo');
    }

    public static function sessions(Builder $q, string $scope): Builder { return self::applyClass($q, 'recycling_sessions', $scope); }
    public static function transactions(Builder $q, string $scope): Builder { return self::applyClass($q, 'transactions', $scope); }
    public static function redemptions(Builder $q, string $scope): Builder { return self::applyClass($q, 'reward_redemptions', $scope); }
    public static function platformBatches(Builder $q, string $scope): Builder { return self::applyClass($q, 'compactor_batches', $scope); }
    public static function platformDeposits(Builder $q, string $scope): Builder { return self::applyClass($q, 'composter_deposits', $scope); }

    public static function accounts(Builder $q, string $scope): Builder
    {
        if (!in_array($scope, ['real', 'demo', 'quarantine'], true)) throw new InvalidArgumentException('Unknown scope');
        return match ($scope) {
            'real' => $q->whereRaw("COALESCE(account_role, role) <> 'demo'"),
            'demo' => $q->whereRaw("COALESCE(account_role, role) = 'demo'"),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /** Legacy real ledger rows without a source remain real; linked origins must agree. */
    public static function realPoints(Builder $q, bool $platform): Builder
    {
        return $q->where(fn ($q) => $q->whereNull('session_id')->orWhereIn('session_id',
            self::sessions(\App\Models\RecyclingSession::query(), 'real')->select('id')))
            ->where(fn ($q) => $q->whereNull('transaction_id')->orWhereIn('transaction_id',
                self::transactions(\App\Models\Transaction::query(), 'real')->select('id')))
            ->where(function ($q) use ($platform) {
                $q->whereNull('source');
                if ($platform) {
                    $q->orWhere(fn ($q) => $q->where('source', 'compactor')->whereIn('source_id',
                        self::platformBatches(\App\Models\CompactorBatch::query(), 'real')->select('id')))
                        ->orWhere(fn ($q) => $q->where('source', 'composter')->whereIn('source_id',
                            self::platformDeposits(\App\Models\ComposterDeposit::query(), 'real')->select('id')));
                }
            });
    }

    public static function applyClass(Builder $query, string $entity, string $class): Builder
    {
        if (!in_array($entity, ['recycling_sessions', 'transactions', 'reward_redemptions', 'user_payout_accounts', 'compactor_batches', 'composter_deposits'], true)
            || $query->getModel()->getTable() !== $entity
            || !in_array($class, ['real', 'demo', 'quarantine', 'unresolved'], true)) {
            throw new InvalidArgumentException('Unknown record entity or classification');
        }
        // Eloquent's boolean cast treats every nonzero TINYINT as true.
        $known = "$entity.is_demo <> 0 OR " . self::manifest($entity, $entity);
        if ($entity === 'recycling_sessions') $known .= " OR CAST($entity.session_code AS BINARY) LIKE 'DEMO-%'";
        if ($entity === 'reward_redemptions') {
            $known .= " OR CAST($entity.voucher_code AS BINARY) LIKE 'DEMO-%'"
                . " OR CAST($entity.payout_method AS BINARY) = 'simulated'";
        }
        if ($entity === 'transactions') {
            $known .= " OR EXISTS (SELECT 1 FROM recycling_sessions AS origin_session"
                . " WHERE origin_session.id = transactions.session_id AND (origin_session.is_demo <> 0"
                . " OR CAST(origin_session.session_code AS BINARY) LIKE 'DEMO-%' OR "
                . self::manifest('recycling_sessions', 'origin_session') . '))';
        }
        $annotation = "(SELECT CASE WHEN CAST(annotation.classification AS BINARY) IN ('real', 'demo', 'quarantine')"
            . " THEN annotation.classification ELSE 'quarantine' END FROM demo_data_annotations AS annotation"
            . " WHERE annotation.entity_type = '$entity' AND annotation.entity_id = $entity.id"
            . ' ORDER BY annotation.revision DESC LIMIT 1)';
        $expression = "CASE WHEN ($known) THEN 'demo' ELSE COALESCE($annotation,"
            . " CASE WHEN $entity.is_demo = 0 THEN 'real' ELSE 'unresolved' END) END";
        return $query->whereRaw("($expression) = ?", [$class]);
    }

    private static function manifest(string $entity, string $table): string
    {
        return "EXISTS (SELECT 1 FROM demo_source_keys AS demo_source WHERE demo_source.entity_type = '$entity'"
            . " AND demo_source.entity_id = $table.id)";
    }
}
