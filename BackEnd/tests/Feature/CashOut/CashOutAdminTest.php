<?php

namespace Tests\Feature\CashOut;

use App\Models\AdminLog;
use App\Models\CashOutAction;
use App\Models\PointsHistory;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\CashOut\CashOutNotifier;
use App\Services\CashOut\CashOutService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReadsExcelDownloads;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CashOutAdminTest extends TestCase
{
    use RefreshDatabase, ReadsExcelDownloads, MakesRedemptions;

    private User $admin;
    private User $user;
    private RewardRedemption $redemption;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Asia/Kuala_Lumpur'));
        $this->admin = User::create(['name' => 'Payout Admin', 'email' => 'payout-admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        $this->user = User::create(['name' => 'Payout User', 'email' => 'payout-user@test.local', 'role' => 'user', 'is_verified' => 1, 'total_points' => 500]);
        $this->redemption = $this->row();
        Sanctum::actingAs($this->admin, ['*']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function row(array $overrides = []): RewardRedemption
    {
        $row = $this->realRedemption(array_merge([
            'user_id' => $this->user->id, 'reward_name' => 'Cash Redemption', 'points_spent' => 500,
            'amount_sen' => 500, 'cash_amount_rm' => '5.00', 'ewallet_provider' => 'Maybank',
            'ewallet_account' => '701234564821', 'destination_type' => 'bank', 'bank_code' => 'maybank',
            'payout_status' => 'pending', 'payout_method' => 'manual', 'provenance' => 'live',
            'user_name_snapshot' => $this->user->name, 'user_email_snapshot' => $this->user->email,
        ], $overrides));
        if (isset($overrides['created_at'])) {
            $row->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return $row;
    }

    private function action(string $action, array $input = [], ?RewardRedemption $row = null)
    {
        return $this->postJson('/api/admin/cash-outs/' . ($row ?? $this->redemption)->id . '/' . $action,
            array_merge(['action_id' => (string) Str::uuid()], $input));
    }

    private function claim(): string
    {
        return $this->action('claim')->assertOk()->json('claim_token');
    }

    public function test_claim_returns_token_and_sets_processing(): void
    {
        $response = $this->action('claim')->assertOk()->assertJsonPath('status', 'processing');
        $this->assertTrue(Str::isUuid($response->json('claim_token')));
        $r = $this->redemption->fresh();
        $this->assertSame('processing', $r->payout_status);
        $this->assertSame($this->admin->id, (int) $r->claimed_by);
        $this->assertSame($response->json('claim_token'), $r->claim_token);
        $this->assertNotNull($r->claimed_at);
        $this->assertDatabaseHas('cash_out_actions', ['redemption_id' => $r->id, 'action' => 'claim', 'actor_id' => $this->admin->id]);
        $this->assertSame(1, AdminLog::where('target_id', $r->id)->count());
    }

    // Live test 29 Nov: a bank reference typed with spaces (as shown in the Maybank app) did nothing.
    public function test_paid_accepts_reference_with_inner_spaces(): void
    {
        $token = $this->claim();
        $this->action('paid', ['claim_token' => $token, 'reference' => 'MBB 2911 0099'])->assertOk()->assertJsonPath('status', 'paid');
        $this->assertSame('MBB 2911 0099', $this->redemption->fresh()->payout_reference);
    }

    public function test_paid_requires_current_token(): void
    {
        $token = $this->claim();
        foreach ([null, (string) Str::uuid()] as $badToken) {
            $this->action('paid', ['claim_token' => $badToken, 'reference' => 'BANK-1'])
                ->assertConflict()->assertJsonPath('code', 'stale_claim');
        }
        $this->assertSame('processing', $this->redemption->fresh()->payout_status);
        $this->action('paid', ['claim_token' => $token, 'reference' => '   '])->assertUnprocessable();
        $this->action('paid', ['claim_token' => $token, 'reference' => 'BANK-1'])->assertOk()->assertJsonPath('status', 'paid');
        $this->assertSame('BANK-1', $this->redemption->fresh()->payout_reference);
        $this->assertSame($this->admin->id, (int) $this->redemption->fresh()->paid_by);
        $this->assertTrue($this->redemption->fresh()->paid_at->equalTo(now()));
    }

    public function test_stale_token_from_old_tab_is_409_and_changes_nothing(): void
    {
        $old = $this->claim();
        $this->action('release', ['claim_token' => $old])->assertOk();
        $current = $this->claim();
        $this->assertNotSame($old, $current);
        $before = $this->redemption->fresh()->getAttributes();
        $actions = CashOutAction::count();
        $logs = AdminLog::count();
        foreach (['paid', 'release', 'needs-check'] as $action) {
            $this->action($action, ['claim_token' => $old, 'reference' => 'OLD-TAB'])
                ->assertConflict()->assertJsonPath('code', 'stale_claim');
        }
        $this->assertSame($before, $this->redemption->fresh()->getAttributes());
        $this->assertSame($actions, CashOutAction::count());
        $this->assertSame($logs, AdminLog::count());
    }

    public function test_paid_same_action_id_same_reference_returns_stored_result(): void
    {
        $payload = ['action_id' => (string) Str::uuid(), 'claim_token' => $this->claim(), 'reference' => 'BANK-RETRY'];
        $first = $this->action('paid', $payload)->assertOk()->json();
        Carbon::setTestNow(now()->addHour());
        $this->assertSame($first, $this->action('paid', $payload)->assertOk()->json());
        $this->assertSame(1, CashOutAction::where('action_id', $payload['action_id'])->count());
        $this->assertSame(2, AdminLog::count());
        $this->assertSame(500, (int) $this->user->fresh()->total_points);
    }

    public function test_paid_same_action_id_other_reference_is_409(): void
    {
        $payload = ['action_id' => (string) Str::uuid(), 'claim_token' => $this->claim(), 'reference' => 'BANK-ORIGINAL'];
        $this->action('paid', $payload)->assertOk();
        $this->action('paid', array_replace($payload, ['reference' => 'BANK-OTHER']))->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->assertSame('BANK-ORIGINAL', $this->redemption->fresh()->payout_reference);
        $this->assertSame(2, CashOutAction::count());
    }

    public function test_release_returns_to_pending(): void
    {
        $this->action('release', ['claim_token' => $this->claim()])->assertOk()->assertJsonPath('status', 'pending');
        $r = $this->redemption->fresh();
        $this->assertNull($r->claim_token);
        $this->assertNull($r->claimed_by);
        $this->assertNull($r->claimed_at);
        $this->assertSame(500, (int) $this->user->fresh()->total_points);
    }

    public function test_reject_only_from_pending(): void
    {
        $this->claim();
        $this->action('reject', ['reason_code' => 'not_registered'])->assertConflict()
            ->assertJsonPath('code', 'invalid_state')->assertJsonPath('current_status', 'processing');
        $this->assertDatabaseCount('points_history', 0);
        $this->assertSame(500, (int) $this->user->fresh()->total_points);
    }

    public function test_reject_refunds_exactly_once(): void
    {
        $payload = ['action_id' => (string) Str::uuid(), 'reason_code' => 'not_registered'];
        $first = $this->action('reject', $payload)->assertOk()->assertJsonPath('status', 'rejected')->json();
        $this->assertSame($first, $this->action('reject', $payload)->assertOk()->json());
        $this->action('reject', ['reason_code' => 'name_mismatch'])->assertConflict()->assertJsonPath('code', 'invalid_state');
        $this->assertSame(1000, (int) $this->user->fresh()->total_points);
        $history = PointsHistory::where('type', 'refund')->sole();
        $this->assertSame(500, (int) $history->points_change);
        $this->assertSame(1000, (int) $history->balance_after);
        $this->assertSame($history->id, (int) $this->redemption->fresh()->refund_points_history_id);
        $this->assertNotNull($this->redemption->fresh()->refunded_at);
        $this->assertDatabaseCount('cash_out_actions', 1);
        $this->assertDatabaseCount('admin_logs', 1);
    }

    public function test_reject_other_requires_text(): void
    {
        $this->action('reject', ['reason_code' => 'other', 'reason_text' => '   '])->assertUnprocessable();
        $this->action('reject', ['reason_code' => 'invalid'])->assertUnprocessable();
        $this->assertSame('pending', $this->redemption->fresh()->payout_status);
        $this->assertDatabaseCount('cash_out_actions', 0);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_needs_check_keeps_claim_and_flags(): void
    {
        $token = $this->claim();
        $this->action('needs-check', ['claim_token' => $token, 'note' => 'App timed out after transfer'])->assertOk()->assertJsonPath('status', 'processing');
        $r = $this->redemption->fresh();
        $this->assertSame($token, $r->claim_token);
        $this->assertSame($this->admin->id, (int) $r->claimed_by);
        $this->assertTrue($r->needs_reconciliation);
        $this->assertSame('App timed out after transfer', $r->reconciliation_note);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_resolve_needs_token_and_flag(): void
    {
        $token = $this->claim();
        $this->action('resolve', ['claim_token' => $token, 'resolution' => 'release'])->assertConflict()->assertJsonPath('code', 'invalid_state');
        $this->action('needs-check', ['claim_token' => $token])->assertOk();
        $this->action('resolve', ['claim_token' => (string) Str::uuid(), 'resolution' => 'paid', 'reference' => 'CHECKED'])
            ->assertConflict()->assertJsonPath('code', 'stale_claim');
        foreach (['paid', 'release'] as $action) {
            $this->action($action, ['claim_token' => $token, 'reference' => 'CHECKED'])->assertConflict()->assertJsonPath('code', 'invalid_state');
        }
        $this->action('resolve', ['claim_token' => $token, 'resolution' => 'release'])->assertOk()->assertJsonPath('status', 'pending');
        $this->assertFalse($this->redemption->fresh()->needs_reconciliation);
        $newToken = $this->claim();
        $this->action('needs-check', ['claim_token' => $newToken])->assertOk();
        $this->action('resolve', ['claim_token' => $newToken, 'resolution' => 'paid', 'reference' => 'CHECKED'])
            ->assertOk()->assertJsonPath('status', 'paid');
        $this->assertSame('CHECKED', $this->redemption->fresh()->payout_reference);
    }

    public function test_list_filters_and_summary_exclude_legacy(): void
    {
        $this->redemption->forceFill(['created_at' => now()->subHours(25)])->save();
        $processing = $this->row(['payout_status' => 'processing', 'claimed_by' => $this->admin->id]);
        $check = $this->row(['payout_status' => 'processing', 'needs_reconciliation' => true]);
        $paid = $this->row(['payout_status' => 'paid', 'amount_sen' => 700, 'paid_at' => now(), 'created_at' => now()->subMonth()]);
        $this->row(['payout_status' => 'paid', 'amount_sen' => 4000, 'provenance' => 'legacy', 'paid_at' => now()]);
        $this->getJson('/api/admin/cash-outs?status=awaiting')->assertOk()->assertJsonCount(1, 'cash_outs.data')
            ->assertJsonPath('cash_outs.data.0.id', $this->redemption->id)->assertJsonPath('summary.waiting_count', 1)
            ->assertJsonPath('summary.waiting_sen', 500)->assertJsonPath('summary.paid_month_count', 1)
            ->assertJsonPath('summary.paid_month_sen', 700);
        foreach (['in_transfer' => $processing->id, 'needs_check' => $check->id, 'paid' => $paid->id] as $status => $id) {
            $this->getJson('/api/admin/cash-outs?status=' . $status)->assertOk()->assertJsonCount(1, 'cash_outs.data')->assertJsonPath('cash_outs.data.0.id', $id);
        }
    }

    public function test_awaiting_sorted_oldest_first(): void
    {
        $old = $this->row(['created_at' => now()->subDays(3)]);
        $this->getJson('/api/admin/cash-outs?status=awaiting')->assertOk()->assertJsonPath('cash_outs.data.0.id', $old->id);
    }

    public function test_overdue_flag_uses_due_date(): void
    {
        $this->redemption->forceFill(['created_at' => Carbon::parse('2026-11-27 15:00:00', 'Asia/Kuala_Lumpur')])->save();
        $this->getJson('/api/admin/cash-outs/' . $this->redemption->id)->assertOk()
            ->assertJsonPath('cash_out.due_at', '2026-11-30T15:00:00+08:00')->assertJsonPath('cash_out.overdue', false);
        Carbon::setTestNow(Carbon::parse('2026-11-30 15:00:01', 'Asia/Kuala_Lumpur'));
        $this->getJson('/api/admin/cash-outs/' . $this->redemption->id)->assertOk()->assertJsonPath('cash_out.overdue', true);
        $this->getJson('/api/admin/cash-outs')->assertOk()->assertJsonPath('summary.overdue_count', 1);
    }

    public function test_non_admin_forbidden(): void
    {
        Sanctum::actingAs($this->user, ['*']);
        $this->getJson('/api/admin/cash-outs')->assertForbidden();
        $this->getJson('/api/admin/cash-outs/' . $this->redemption->id)->assertForbidden();
        foreach (['claim', 'release', 'needs-check', 'resolve', 'paid', 'reject'] as $action) {
            $this->action($action)->assertForbidden();
        }
    }

    public function test_admin_redemptions_list_excludes_cash_rows(): void
    {
        $this->realRedemption(['user_id' => $this->user->id, 'reward_name' => 'Voucher', 'points_spent' => 100]);
        $this->getJson('/api/admin/redemptions')->assertOk()->assertJsonCount(1, 'redemptions.data')
            ->assertJsonPath('redemptions.data.0.reward_name', 'Voucher');
    }

    public function test_export_masks_cash_accounts(): void
    {
        $this->row(['destination_type' => 'ewallet', 'bank_code' => null, 'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789']);
        $rows = $this->excelTable($this->get('/api/admin/redemptions/export'));
        $accounts = array_column(array_slice($rows, 1), 7);
        $this->assertContains('•••• 4821', $accounts);
        $this->assertContains('+60 12-••• 6789', $accounts);
        $this->assertNotContains('701234564821', $accounts);
        $this->assertNotContains('60123456789', $accounts);
    }

    public function test_other_admin_cannot_use_the_holders_token(): void
    {
        $token = $this->claim();
        $other = User::create(['name' => 'Other Admin', 'email' => 'other-payout-admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        Sanctum::actingAs($other, ['*']);
        $this->getJson('/api/admin/cash-outs/' . $this->redemption->id)->assertOk()->assertJsonMissingPath('cash_out.claim_token');
        $this->action('paid', ['claim_token' => $token, 'reference' => 'WRONG-ACTOR'])->assertConflict()->assertJsonPath('code', 'stale_claim');
    }

    public function test_action_id_cannot_be_reused_for_other_row_actor_or_action(): void
    {
        $id = (string) Str::uuid();
        $this->action('claim', ['action_id' => $id])->assertOk();
        $this->action('claim', ['action_id' => $id], $this->row())->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->action('reject', ['action_id' => $id, 'reason_code' => 'not_registered'])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $other = User::create(['name' => 'Other Admin', 'email' => 'other-action-admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        Sanctum::actingAs($other, ['*']);
        $this->action('claim', ['action_id' => $id])->assertConflict()->assertJsonPath('code', 'operation_conflict');
    }

    public function test_admin_actions_cannot_transition_billplz_requests(): void
    {
        foreach ([['pending', false], ['processing', false], ['processing', true]] as [$status, $needsCheck]) {
            $this->redemption->update(['payout_method' => 'billplz', 'payout_status' => $status, 'needs_reconciliation' => $needsCheck,
                'claimed_by' => $this->admin->id, 'claim_token' => $token = (string) Str::uuid()]);
            foreach (['claim', 'release', 'needs-check', 'resolve', 'paid', 'reject'] as $action) {
                $this->action($action, ['claim_token' => $token, 'reference' => 'GATEWAY', 'resolution' => 'release', 'reason_code' => 'other', 'reason_text' => 'No override'])
                    ->assertConflict()->assertJsonPath('code', 'not_payable');
            }
            $this->assertSame($status, $this->redemption->fresh()->payout_status);
            $this->assertSame($needsCheck, $this->redemption->fresh()->needs_reconciliation);
        }
        $this->assertDatabaseCount('cash_out_actions', 0);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_all_action_retries_return_the_stored_results(): void
    {
        $claim = ['action_id' => (string) Str::uuid()];
        $first = $this->action('claim', $claim)->assertOk()->json();
        $this->assertSame($first, $this->action('claim', $claim)->assertOk()->json());
        $release = ['action_id' => (string) Str::uuid(), 'claim_token' => $first['claim_token']];
        $result = $this->action('release', $release)->assertOk()->json();
        $this->assertSame($result, $this->action('release', $release)->assertOk()->json());
        $token = $this->claim();
        $check = ['action_id' => (string) Str::uuid(), 'claim_token' => $token, 'note' => 'Unsure'];
        $result = $this->action('needs-check', $check)->assertOk()->json();
        $this->assertSame($result, $this->action('needs-check', $check)->assertOk()->json());
        $this->action('needs-check', array_replace($check, ['note' => 'Different note']))->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $resolve = ['action_id' => (string) Str::uuid(), 'claim_token' => $token, 'resolution' => 'paid', 'reference' => 'RESOLVED'];
        $result = $this->action('resolve', $resolve)->assertOk()->json();
        $this->assertSame($result, $this->action('resolve', $resolve)->assertOk()->json());
        $this->assertDatabaseCount('cash_out_actions', 5);
        $this->assertDatabaseCount('admin_logs', 5);
    }

    public function test_queue_write_failure_rolls_back_refund_state_and_audit(): void
    {
        $this->app->instance(CashOutNotifier::class, new class extends CashOutNotifier {
            public function queueFor(RewardRedemption $redemption, string $event): void
            {
                throw new \RuntimeException('Queue write failed');
            }
        });
        try {
            app(CashOutService::class)->reject($this->redemption, $this->admin, (string) Str::uuid(), 'not_registered', null);
            $this->fail('Expected the final queue write to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Queue write failed', $e->getMessage());
        }
        $this->assertSame(500, (int) $this->user->fresh()->total_points);
        $this->assertSame('pending', $this->redemption->fresh()->payout_status);
        $this->assertNull($this->redemption->fresh()->refund_points_history_id);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('cash_out_actions', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }
}
