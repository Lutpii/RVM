<?php

namespace App\Support;

use App\Models\RewardRedemption;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * One voucher lifetime for every voucher: 14 days (336 hours) from redemption.
 * An unused voucher expires at the deadline and its spent points are
 * forfeited (no refund, no restock). Rows from before this rule have no
 * deadline ("No expiry date") and never expire.
 *
 * Status precedence: unavailable > used > expired (now >= deadline) > valid.
 * Only a real, unused, unexpired voucher can be fulfilled.
 */
final class VoucherPolicy
{
    public const VALID_HOURS = 336;

    public const STATUSES = ['all', 'valid', 'used', 'expired', 'simulated', 'simulated_used', 'simulated_expired', 'unavailable'];

    /** Generator-only scoped clock; never set from HTTP input. */
    private static ?Carbon $synthetic = null;

    public static function now(): Carbon
    {
        return self::$synthetic ? self::$synthetic->copy() : Carbon::now();
    }

    /** Runs $action with now() pinned to $at; the previous clock is restored even on error. */
    public static function withSyntheticTime(Carbon $at, callable $action): mixed
    {
        $previous = self::$synthetic;
        self::$synthetic = $at->copy();
        try {
            return $action();
        } finally {
            self::$synthetic = $previous;
        }
    }

    /** @return array{issued_at: Carbon, expires_at: Carbon} both in UTC */
    public static function issueTimes(Carbon $issuedAt): array
    {
        $issued = $issuedAt->copy()->utc();
        return ['issued_at' => $issued, 'expires_at' => $issued->copy()->addHours(self::VALID_HOURS)];
    }

    public static function isExpired(RewardRedemption $r, ?Carbon $at = null): bool
    {
        return $r->expires_at !== null && ($at ?? self::now())->gte($r->expires_at);
    }

    /** @return array{is_demo: bool, fulfillable: bool, status: string, notice: ?string} */
    public static function status(RewardRedemption $r, ?Carbon $at = null): array
    {
        $class = RecordClass::ofRedemption($r);
        $demo = $class === 'demo';
        if (!$demo && $class !== 'real') {
            return ['is_demo' => false, 'fulfillable' => false, 'status' => 'unavailable',
                'notice' => __('messages.voucher_not_fulfillable')];
        }
        $state = $r->used_at ? 'used' : (self::isExpired($r, $at) ? 'expired' : 'valid');
        return ['is_demo' => $demo, 'fulfillable' => !$demo && $state === 'valid',
            'status' => $demo ? ($state === 'valid' ? 'simulated' : 'simulated_'.$state) : $state,
            'notice' => $demo ? __('messages.voucher_demo_notice') : null];
    }

    /** Filters vouchers by the same classification as status(), evaluated at $at. */
    public static function applyStatus(Builder $query, string $status, Carbon $at): Builder
    {
        if (!in_array($status, self::STATUSES, true)) throw new InvalidArgumentException('Unknown voucher status');
        if ($status === 'all') return $query;

        $query->whereNull('reward_redemptions.ewallet_provider')->whereNotNull('reward_redemptions.voucher_code');
        if ($status === 'unavailable') {
            return $query->where(fn ($w) => $w
                ->whereIn('reward_redemptions.id', self::idsOfClass('quarantine'))
                ->orWhereIn('reward_redemptions.id', self::idsOfClass('unresolved')));
        }

        ReportingScope::applyClass($query, 'reward_redemptions', str_starts_with($status, 'simulated') ? 'demo' : 'real');
        $state = match ($status) { 'valid', 'simulated' => 'valid', 'used', 'simulated_used' => 'used', default => 'expired' };
        $utc = $at->copy()->utc()->format('Y-m-d H:i:s');
        return match ($state) {
            'used' => $query->whereNotNull('reward_redemptions.used_at'),
            'valid' => $query->whereNull('reward_redemptions.used_at')->where(fn ($w) => $w
                ->whereNull('reward_redemptions.expires_at')->orWhere('reward_redemptions.expires_at', '>', $utc)),
            'expired' => $query->whereNull('reward_redemptions.used_at')->where('reward_redemptions.expires_at', '<=', $utc),
        };
    }

    /** Unused, unexpired vouchers at $at (deadline in the future, or none). */
    public static function applyActive(Builder $query, Carbon $at): Builder
    {
        $utc = $at->copy()->utc()->format('Y-m-d H:i:s');
        return $query->whereNull('reward_redemptions.ewallet_provider')->whereNotNull('reward_redemptions.voucher_code')
            ->whereNull('reward_redemptions.used_at')
            ->where(fn ($w) => $w->whereNull('reward_redemptions.expires_at')->orWhere('reward_redemptions.expires_at', '>', $utc));
    }

    private static function idsOfClass(string $class): \Illuminate\Database\Query\Builder
    {
        return ReportingScope::applyClass(RewardRedemption::query()->select('reward_redemptions.id'), 'reward_redemptions', $class)->toBase();
    }
}
