<?php

namespace Tests\Feature\CashOut;

use App\Models\PointsHistory;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CashOutMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_out_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('reward_redemptions', [
            'payout_status', 'payout_method', 'destination_type', 'bank_code', 'amount_sen',
            'rate_snapshot', 'claimed_by', 'claimed_at', 'claim_token', 'payout_reference',
            'paid_at', 'paid_by', 'reject_reason', 'refunded_at', 'refund_points_history_id',
            'operation_id', 'create_payload_hash', 'needs_reconciliation', 'reconciliation_note',
            'user_name_snapshot', 'user_email_snapshot', 'telegram_message_id', 'provenance',
        ]));
        foreach (['app_settings', 'user_payout_accounts', 'cash_out_actions', 'cash_out_notifications'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    private function user(): User
    {
        return User::create(['name' => 'Migration User', 'email' => 'migration@test.local', 'total_points' => 1000]);
    }

    public function test_points_history_accepts_refund_type(): void
    {
        $row = PointsHistory::create(['user_id' => $this->user()->id, 'points_change' => 500,
            'balance_after' => 1000, 'type' => 'refund', 'description' => 'Cash-out refund']);
        $this->assertSame('refund', $row->fresh()->type);
    }

    public function test_legacy_backfill_marks_old_cash_rows_paid(): void
    {
        $user = $this->user();
        $r = RewardRedemption::create(['user_id' => $user->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 500, 'cash_amount_rm' => 1.25, 'ewallet_provider' => 'Boost', 'ewallet_account' => '0123456789']);
        $migration = require database_path('migrations/2026_11_30_000007_backfill_legacy_cash_redemptions.php');
        $migration->up();
        $r->refresh();
        $this->assertSame('paid', $r->payout_status);
        $this->assertSame('LEGACY', $r->payout_reference);
        $this->assertSame('legacy', $r->provenance);
        $this->assertSame(125, $r->amount_sen);
        $this->assertTrue($r->paid_at->equalTo($r->created_at));
        $this->assertSame('Migration User', $r->user_name_snapshot);
    }

    public function test_voucher_rows_untouched_by_backfill(): void
    {
        $r = RewardRedemption::create(['user_id' => $this->user()->id, 'reward_name' => 'Voucher', 'points_spent' => 100]);
        $before = $r->fresh()->getAttributes();
        (require database_path('migrations/2026_11_30_000007_backfill_legacy_cash_redemptions.php'))->up();
        $this->assertSame($before, $r->fresh()->getAttributes());
    }
}
