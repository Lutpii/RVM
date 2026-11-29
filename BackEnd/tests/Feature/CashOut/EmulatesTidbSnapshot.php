<?php

namespace Tests\Feature\CashOut;

use App\Services\CashOut\CashOutException;
use Illuminate\Support\Facades\DB;

/**
 * X35/X39: TiDB plain reads use the snapshot taken when the transaction began, i.e. before a lock wait.
 * MySQL fixes the snapshot at the first plain read, so read once, let a peer connection commit, then act
 * inside the same transaction. Needs committed fixtures (DatabaseMigrations, not RefreshDatabase).
 */
trait EmulatesTidbSnapshot
{
    private function afterStaleSnapshot(callable $concurrent, callable $act): mixed
    {
        config(['database.connections.cash_out_peer' => config('database.connections.mysql')]);
        DB::beginTransaction();
        try {
            DB::select('SELECT COUNT(*) AS n FROM reward_redemptions');
            $concurrent(DB::connection('cash_out_peer'));

            return $act();
        } finally {
            DB::rollBack();
            DB::disconnect('cash_out_peer');
        }
    }

    private function cashOutError(callable $act): ?string
    {
        try {
            $act();
        } catch (CashOutException $e) {
            return $e->errorCode;
        }

        return null;
    }
}
