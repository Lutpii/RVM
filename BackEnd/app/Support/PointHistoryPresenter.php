<?php

namespace App\Support;

use App\Models\{PointNotice, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class PointHistoryPresenter
{
    /** Fetch only the page's public reason fields; seen status never hides history. */
    public static function reasons(User $user, string $currency, string $table, Collection $ids): Collection
    {
        if ($ids->isEmpty()) return collect();
        return PointNotice::where('user_id', $user->id)->where('currency', $currency)->where('ledger_table', $table)
            ->whereIn('ledger_id', $ids)->get(['ledger_id', 'reason_code', 'reason_text'])
            ->mapWithKeys(fn ($notice) => [$notice->ledger_id => ['code' => $notice->reason_code, 'text' => $notice->reason_text]]);
    }

    /** Read decimals before model integer casts can truncate historical BIGINTs. */
    public static function numbers(Model $entry): array
    {
        return ['points_change' => PointNumbers::json($entry->getRawOriginal('points_change')),
            'balance_after' => PointNumbers::json($entry->getRawOriginal('balance_after'))];
    }
}
