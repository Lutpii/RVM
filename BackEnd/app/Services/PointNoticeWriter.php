<?php

namespace App\Services;

use App\Models\PointNotice;
use Illuminate\Support\Facades\DB;
use LogicException;

class PointNoticeWriter
{
    public function record(string $ledgerTable, int $ledgerId, array $publicFields): PointNotice
    {
        if (DB::transactionLevel() === 0) throw new LogicException('Notice must join the balance transaction.');
        if (!in_array($ledgerTable, ['points_history', 'demo_points_history'], true)) throw new LogicException('Unknown point ledger.');
        // Whitelist public data: private operational notes never enter user notices.
        return PointNotice::create(['ledger_table' => $ledgerTable, 'ledger_id' => $ledgerId]
            + array_intersect_key($publicFields, array_flip(['user_id', 'original_user_id', 'currency', 'direction',
                'points', 'balance_after', 'reason_code', 'reason_text'])));
    }
}
