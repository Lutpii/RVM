<?php

namespace Tests\Feature\CashOut;

use App\Models\CashOutNotification;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\Transaction;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Services\CashOut\CashOutNotifier;
use App\Services\CashOut\CashOutService;
use App\Support\OpsPause;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class SimulatedCashOutAdminTest extends SimulatedCashOutTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->admin, ['*']);
    }

    private function action(RewardRedemption $row, string $action, array $input = [])
    {
        return $this->postJson('/api/admin/cash-outs/' . $row->id . '/' . $action,
            array_replace(['action_id' => (string) Str::uuid()], $input));
    }

    private function claim(RewardRedemption $row): string
    {
        return $this->action($row, 'claim')->assertOk()->assertJsonPath('simulated', true)->json('claim_token');
    }

    public function test_full_simulated_lifecycle_claim_release_needs_check_paid(): void
    {
        $row = $this->row();
        $token = $this->claim($row);
        $this->action($row, 'release', ['claim_token' => $token])->assertOk()->assertJsonPath('status', 'pending');
        $next = $this->claim($row);
        $this->assertNotSame($token, $next);
        $this->action($row, 'paid', ['claim_token' => $token])->assertConflict()->assertJsonPath('code', 'stale_claim');
        $this->action($row, 'needs-check', ['claim_token' => $next, 'note' => 'Demo check'])->assertOk()->assertJsonPath('needs_reconciliation', true);
        $this->action($row, 'resolve', ['claim_token' => $next, 'resolution' => 'release'])->assertOk()->assertJsonPath('status', 'pending');
        $next = $this->claim($row);
        $actionId = (string) Str::uuid();
        $this->flag(false);
        OpsPause::set(true, null, 'test');
        foreach ([1, 2] as $_) {
            $this->action($row, 'paid', ['action_id' => $actionId, 'claim_token' => $next, 'reference' => 'Do not store bank reference'])
                ->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('payout_reference', 'SIM-' . $row->id);
        }
        $second = $this->row();
        $token = $this->claim($second);
        $this->action($second, 'needs-check', ['claim_token' => $token])->assertOk();
        $this->action($second, 'resolve', ['claim_token' => $token, 'resolution' => 'paid'])->assertOk()->assertJsonPath('payout_reference', 'SIM-' . $second->id);
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('cash_out_notifications', 0);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_simulated_reject_refunds_demo_once(): void
    {
        $row = $this->row();
        $id = (string) Str::uuid();
        foreach ([1, 2] as $_) {
            $this->action($row, 'reject', ['action_id' => $id, 'reason_code' => 'not_registered'])->assertOk()->assertJsonPath('refunded_points', 500);
        }
        $this->action($row, 'reject', ['reason_code' => 'not_registered'])->assertConflict()->assertJsonPath('code', 'invalid_state');
        $r = $row->fresh();
        $this->assertNotNull($r->demo_refund_history_id);
        $this->assertNull($r->refund_points_history_id);
        $this->assertSame(2500, $this->owner->fresh()->demo_total_points);
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseHas('demo_points_history', ['id' => $r->demo_refund_history_id, 'event_key' => 'cashout-refund:' . $row->id,
            'source_id' => $row->id, 'points_change' => 500, 'type' => 'refund']);
        $this->assertDatabaseCount('demo_points_history', 1);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('cash_out_notifications', 0);
    }

    public function test_quarantine_and_annotated_demo_legacy_rows_are_not_payable(): void
    {
        foreach (['quarantine', 'demo'] as $class) {
            $row = $this->row(null, ['payout_status' => 'processing', 'claimed_by' => $this->admin->id, 'claim_token' => 'test-claim']);
            $this->annotate($row, $class);
            foreach (['paid', 'resend-notification', 'release', 'needs-check', 'resolve'] as $action) {
                $this->action($row, $action, ['claim_token' => 'test-claim', 'reference' => 'BANK', 'resolution' => 'paid'])
                    ->assertConflict()->assertJsonPath('code', 'not_payable');
            }
            $row->update(['payout_status' => 'pending']);
            $this->action($row, 'reject', ['reason_code' => 'not_registered'])->assertConflict()->assertJsonPath('code', 'not_payable');
            $this->action($row, 'claim')->assertConflict()->assertJsonPath('code', 'not_payable');
            $this->postJson('/api/admin/vouchers/' . $row->id . '/use')->assertNotFound();
            $this->assertNull($row->fresh()->used_at);
            $detail = $this->getJson('/api/admin/cash-outs/' . $row->id)->assertOk();
            $detail->assertJsonPath('cash_out.destination.account', null)->assertJsonPath('cash_out.destination.how_to_pay', null);
        }
        $this->assertDatabaseCount('cash_out_actions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('cash_out_notifications', 0);
    }

    public function test_real_queue_summary_and_badge_exclude_demo(): void
    {
        $real = $this->row(false);
        $this->row(true);
        $legacyDemo = $this->row(null);
        $this->annotate($legacyDemo, 'demo');
        $this->row(null);
        $quarantine = $this->row(false);
        $this->annotate($quarantine, 'quarantine');
        $this->row(true, ['payout_status' => 'paid', 'paid_at' => now()]);
        $this->row(false, ['payout_status' => 'paid', 'paid_at' => now()]);
        $default = $this->getJson('/api/admin/cash-outs')->assertOk()->assertJsonPath('summary.waiting_count', 1)
            ->assertJsonPath('summary.waiting_sen', 500)->assertJsonPath('summary.paid_month_count', 1)->assertJsonPath('cash_outs.total', 1);
        $this->assertSame($real->id, $default->json('cash_outs.data.0.id'));
        $this->getJson('/api/admin/cash-outs?scope=demo')->assertOk()->assertJsonPath('summary.waiting_count', 2)
            ->assertJsonPath('summary.paid_month_count', 1)->assertJsonPath('cash_outs.total', 2)->assertJsonPath('cash_outs.data.0.simulated', true);
        $this->getJson('/api/admin/cash-outs?scope=all')->assertUnprocessable();
        $this->assertSame(1, app(CashOutService::class)->adminSummary()['waiting_count']);
    }

    public function test_simulated_detail_has_no_payment_instructions(): void
    {
        $row = $this->row();
        $this->getJson('/api/admin/cash-outs/' . $row->id)->assertOk()->assertJsonPath('cash_out.simulated', true)
            ->assertJsonPath('cash_out.destination.account', null)->assertJsonPath('cash_out.destination.how_to_pay', null)
            ->assertJsonPath('cash_out.email_enabled', false)->assertJsonPath('cash_out.notice', 'Demo request. Do not transfer money.');
    }

    public function test_reloaded_claimed_simulated_detail_keeps_claim_token(): void
    {
        $row = $this->row();
        $token = $this->claim($row);
        $this->getJson('/api/admin/cash-outs/' . $row->id)->assertOk()->assertJsonPath('cash_out.claim_token', $token);
        Sanctum::actingAs($this->owner, ['*']);
        $this->getJson('/api/admin/cash-outs/' . $row->id)->assertForbidden();
        $other = $this->admin->replicate(['display_no']);
        $other->email = 'other-admin@test.local';
        $other->save();
        Sanctum::actingAs($other, ['*']);
        $this->getJson('/api/admin/cash-outs/' . $row->id)->assertOk()->assertJsonMissingPath('cash_out.claim_token');
        $this->getJson('/api/admin/cash-outs?scope=demo&status=in_transfer')->assertOk()->assertJsonMissingPath('cash_outs.data.0.claim_token');
    }

    public function test_high_earning_counts_real_only(): void
    {
        config(['rvm.high_earning_points_7d' => 1000]);
        $row = $this->row(false);
        $realMachine = RvmMachine::create(['machine_code' => 'REAL-EARN', 'name' => 'Real machine', 'location_name' => 'Lab', 'status' => 'active']);
        $demoMachine = RvmMachine::create(['machine_code' => 'DEMO-EARN', 'name' => 'Demo machine', 'location_name' => 'Lab', 'status' => 'active']);
        $demoMachine->forceFill(['is_demo' => true])->save();
        $real = RecyclingSession::create(['user_id' => $this->owner->id, 'machine_id' => $realMachine->id, 'session_code' => 'REAL-HISTORY', 'status' => 'completed']);
        $demo = RecyclingSession::create(['user_id' => $this->owner->id, 'machine_id' => $demoMachine->id, 'session_code' => 'DEMO-HISTORY', 'status' => 'completed']);
        foreach ([[$real, 400], [$demo, 800]] as [$session, $points]) {
            PointsHistory::create(['user_id' => $this->owner->id, 'session_id' => $session->id, 'type' => 'earned', 'points_change' => $points, 'balance_after' => 0]);
        }
        PointsHistory::create(['user_id' => $this->owner->id, 'source' => 'composter', 'source_id' => 1, 'type' => 'earned', 'points_change' => 800, 'balance_after' => 0]);
        $tx = Transaction::create(['user_id' => $this->owner->id, 'session_id' => $demo->id, 'machine_id' => $demoMachine->id,
            'material_selected' => 'plastic', 'weight_grams' => 1, 'points_earned' => 900]);
        PointsHistory::create(['user_id' => $this->owner->id, 'transaction_id' => $tx->id, 'type' => 'earned', 'points_change' => 900, 'balance_after' => 0]);
        $this->getJson('/api/admin/cash-outs/' . $row->id)->assertOk()->assertJsonPath('cash_out.earned_points_7d', 400)->assertJsonPath('cash_out.high_earning', false);
        // Origin stays real even though this owner's current role is demo.
        PointsHistory::create(['user_id' => $this->owner->id, 'type' => 'earned', 'points_change' => 600, 'balance_after' => 0]);
        $this->getJson('/api/admin/cash-outs')->assertOk()->assertJsonPath('cash_outs.data.0.earned_points_7d', 1000)->assertJsonPath('cash_outs.data.0.high_earning', true);
    }

    public function test_unresolved_legacy_request_not_payable_until_classified(): void
    {
        $row = $this->row(null);
        $this->action($row, 'claim')->assertConflict()->assertJsonPath('code', 'not_payable');
        $this->annotate($row, 'real');
        $token = $this->action($row, 'claim')->assertOk()->json('claim_token');
        $this->action($row, 'paid', ['claim_token' => $token, 'reference' => 'REAL-REF'])->assertOk()->assertJsonPath('payout_reference', 'REAL-REF');
    }

    public function test_reject_while_paused_refunds_demo_once(): void
    {
        $row = $this->row();
        $this->flag(false);
        $this->owner->forceFill(['account_role' => 'user'])->save();
        OpsPause::set(true, null, 'test');
        $id = (string) Str::uuid();
        foreach ([1, 2] as $_) $this->action($row, 'reject', ['action_id' => $id, 'reason_code' => 'not_registered'])->assertOk();
        $this->assertSame(2500, $this->owner->fresh()->demo_total_points);
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('demo_points_history', 1);
        $this->assertDatabaseCount('points_history', 0);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    /** @dataProvider nonPayableDeliveries */
    public function test_notifier_never_sends_for_non_payable_even_from_old_outbox(string $class, string $boundary): void
    {
        $notifier = app(CashOutNotifier::class);
        $row = $this->row($class === 'demo' ? true : null, ['payout_status' => 'paid', 'user_email_snapshot' => 'test@test.local']);
        if (in_array($class, ['quarantine', 'annotated_demo'], true)) $this->annotate($row, $class === 'annotated_demo' ? 'demo' : $class);
        if ($boundary === 'queue') {
            $notifier->queueFor($row, 'paid');
            $this->assertSame(0, $row->notifications()->count());
        } else {
            foreach (['telegram', 'email'] as $channel) {
                $status = $boundary === 'dispatch' ? 'pending' : 'failed';
                $n = CashOutNotification::create(['redemption_id' => $row->id, 'event' => 'paid', 'channel' => $channel,
                    'step' => $channel === 'email' ? 'mail' : 'send', 'status' => $status]);
                if ($boundary === 'dispatch') $notifier->dispatch($row->id);
                else $notifier->resend($row);
                $this->assertSame($status, $n->fresh()->status);
                $this->assertSame(0, $n->fresh()->attempts);
            }
        }
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public static function nonPayableDeliveries(): array
    {
        $cases = [];
        foreach (['demo', 'quarantine', 'unresolved', 'annotated_demo'] as $class) {
            foreach (['queue', 'dispatch', 'resend'] as $boundary) $cases[$class . '-' . $boundary] = [$class, $boundary];
        }
        return $cases;
    }

    /** @dataProvider suppressedDeliveries */
    public function test_suppressed_outbox_is_not_dispatched_resent_or_counted_for_drain(string $status): void
    {
        $row = $this->row(false);
        $n = CashOutNotification::create(['redemption_id' => $row->id, 'event' => 'created', 'channel' => 'telegram', 'step' => 'send', 'status' => $status]);
        $n->forceFill(['suppressed_at' => now()])->save();
        if ($status === 'pending') app(CashOutNotifier::class)->dispatch($row->id);
        else app(CashOutNotifier::class)->resend($row);
        $this->assertSame($status, $n->fresh()->status);
        $this->assertSame(0, $n->fresh()->attempts);
        Artisan::call('rvm:ops', ['--status' => true]);
        $this->assertSame(['real' => 0, 'demo' => 0, 'quarantine' => 0, 'unresolved' => 0], json_decode(Artisan::output(), true)['pending_outbox']);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public static function suppressedDeliveries(): array
    {
        return [['pending'], ['failed']];
    }

    public function test_admin_cash_out_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['cash_out_not_payable', 'cash_out_demo_notice'] as $key) {
                $this->assertNotSame('messages.' . $key, trans('messages.' . $key, [], $locale));
            }
        }
    }
}
