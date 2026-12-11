<?php

namespace Tests\Feature;

use App\Models\{DemoPointsHistory, PointsHistory, QrSession, RecyclingSession, RvmMachine, Transaction};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\SimulatedCashOutTestCase;

class ActivityTimelineTest extends SimulatedCashOutTestCase
{
    private function realOwner(): void
    {
        $this->owner->forceFill(['account_role' => 'user'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
    }

    private function adjustment(string $date, array $extra = []): PointsHistory
    {
        $row = PointsHistory::create(array_replace(['user_id' => $this->owner->id, 'points_change' => 3,
            'balance_after' => 100, 'type' => 'earned', 'description' => 'Visible adjustment'], $extra));
        DB::table('points_history')->where('id', $row->id)->update(['created_at' => $date]);
        return $row->fresh();
    }

    public function test_timeline_matrix(): void
    {
        $this->realOwner();
        $machine = RvmMachine::create(['machine_code' => 'ACT-11B', 'name' => 'Activity machine', 'location_name' => 'Lobby', 'status' => 'active']);
        $session = RecyclingSession::create(['user_id' => $this->owner->id, 'machine_id' => $machine->id,
            'session_code' => 'ACT-SESSION', 'status' => 'completed', 'started_at' => '2026-12-03 00:00:00', 'total_items' => 1, 'points_earned' => 7]);
        $tx = Transaction::create(['user_id' => $this->owner->id, 'session_id' => $session->id, 'machine_id' => $machine->id,
            'material_selected' => 'paper', 'is_valid' => true, 'points_earned' => 7]);
        // A mirror with a newer timestamp must not leak through a filter excluding its session.
        $this->adjustment('2026-12-04 12:00:00', ['type' => 'earned', 'session_id' => $session->id, 'transaction_id' => $tx->id, 'points_change' => 7]);
        $voucher = $this->realRedemption(['user_id' => $this->owner->id, 'reward_name' => 'Voucher', 'points_spent' => 10, 'voucher_code' => 'ACT-VOUCHER']);
        DB::table('reward_redemptions')->where('id', $voucher->id)->update(['created_at' => '2026-12-03 00:00:00', 'expires_at' => '2026-12-17 00:00:00']);
        $cash = $this->row(false, ['ewallet_account' => '60123456789', 'claim_token' => 'PRIVATE-TOKEN',
            'create_payload_hash' => 'PRIVATE-HASH', 'reconciliation_note' => 'PRIVATE-NOTE', 'payout_reference' => 'PUBLIC-REF']);
        DB::table('reward_redemptions')->where('id', $cash->id)->update(['created_at' => '2026-12-03 00:00:00']);
        $this->adjustment('2026-12-04 12:00:00', ['type' => 'redeemed', 'description' => 'Cash mirror']);
        $this->adjustment('2026-12-04 12:00:00', ['type' => 'redeemed', 'description' => 'Voucher mirror']);
        $tie1 = $this->adjustment('2026-12-03 00:00:00');
        $tie2 = $this->adjustment('2026-12-03 00:00:00');
        $this->adjustment('2026-12-02 23:59:59');
        $this->adjustment('2026-12-04 00:00:00');
        for ($i = 0; $i < 23; $i++) $this->adjustment('2026-12-10 12:00:00');
        $first = $this->getJson('/api/user/activity')->assertOk()->assertJsonCount(20, 'events');
        $cursor = $first->json('next_cursor');
        $this->assertNotEmpty($cursor);
        $second = $this->getJson('/api/user/activity?'.http_build_query(['cursor' => $cursor]))->assertOk();
        $all = array_merge($first->json('events'), $second->json('events'));
        $this->assertCount(30, $all);
        $this->assertSame(30, count(array_unique(array_column($all, 'id'))));
        $this->assertNull($second->json('next_cursor'));
        $filtered = $this->getJson('/api/user/activity?from=2026-12-03&to=2026-12-03')->assertOk()->assertJsonCount(5, 'events');
        $this->assertSame(['adjustment-'.$tie2->id, 'adjustment-'.$tie1->id, 'cashout-'.$cash->id, 'redemption-'.$voucher->id, 'session-'.$session->id], array_column($filtered->json('events'), 'id'));
        foreach ($filtered->json('events') as $event) {
            $this->assertSame('2026-12-02T16:00:00Z', $event['occurred_at']);
            $this->assertSame('real', $event['currency']);
            $this->assertFalse($event['simulated']);
        }
        $sessionEvent = $this->getJson('/api/user/activity?kind=recycling&material=paper')->assertOk()->assertJsonCount(1, 'events')->json('events.0');
        $this->assertSame(['paper'], $sessionEvent['materials']);
        $this->assertSame(7, $sessionEvent['points']);
        $this->assertSame('ACT-SESSION', $sessionEvent['item']['session_code']);
        $this->getJson('/api/user/activity?from=2026-12-04&kind=recycling&material=paper')->assertOk()->assertJsonCount(0, 'events');
        $this->getJson('/api/user/activity?kind=rewards')->assertOk()->assertJsonCount(2, 'events');
        $this->getJson('/api/user/activity?kind=redemption')->assertOk()->assertJsonCount(1, 'events');
        $payout = $this->getJson('/api/user/activity?kind=cashout')->assertOk()->json('events.0.item');
        $history = $this->getJson('/api/user/redemptions')->assertOk()->json('redemptions.0');
        $this->assertSame($history, $payout);
        $this->assertSame('PUBLIC-REF', $payout['payout_reference']);
        $this->assertStringContainsString('6789', $payout['destination']['masked']);
        foreach (['60123456789', 'PRIVATE-TOKEN', 'PRIVATE-HASH', 'PRIVATE-NOTE', 'ewallet_account', 'claim_token', 'create_payload_hash', 'reconciliation_note'] as $secret) {
            $this->assertStringNotContainsString($secret, $filtered->getContent());
        }
        foreach (['kind=bad', 'material=glass', 'from=2026-02-30', 'to[]=x', 'from=2026-12-04&to=2026-12-03', 'cursor=bad', 'user_id='.$this->admin->id] as $query) {
            $this->getJson('/api/user/activity?'.$query)->assertUnprocessable();
        }
        $this->getJson('/api/user/activity?'.http_build_query(['cursor' => $cursor, 'kind' => 'rewards']))->assertUnprocessable();
        Sanctum::actingAs($this->admin, ['*']);
        $this->getJson('/api/user/activity?'.http_build_query(['cursor' => $cursor]))->assertUnprocessable();
    }

    public function test_activity_current_class_and_kiosk_projection(): void
    {
        $this->realOwner();
        $real = $this->row(false); $demo = $this->row(true); $unknown = $this->row(null);
        $quarantine = $this->row(false); $this->annotate($quarantine, 'quarantine');
        $this->row(false, ['user_id' => $this->admin->id]);
        $this->adjustment('2026-12-03 00:00:00');
        $this->getJson('/api/user/activity?kind=cashout')->assertOk()->assertJsonCount(1, 'events')->assertJsonPath('events.0.id', 'cashout-'.$real->id);
        $this->owner->forceFill(['account_role' => 'demo'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
        $demoHistory = new DemoPointsHistory();
        $demoHistory->forceFill(['user_id' => $this->owner->id, 'type' => 'adjustment', 'points_change' => 4, 'balance_after' => 100,
            'source_kind' => 'admin_adjustment', 'source_id' => $this->admin->id, 'event_key' => 'activity-demo'])->save();
        $this->getJson('/api/user/activity')->assertOk()->assertJsonCount(2, 'events')->assertJsonPath('events.0.currency', 'demo');
        $this->getJson('/api/user/activity?kind=cashout')->assertOk()->assertJsonPath('events.0.id', 'cashout-'.$demo->id)->assertJsonPath('events.0.simulated', true);
        $this->realOwner();
        $machine = RvmMachine::create(['machine_code' => 'ACT-KIOSK', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'act-qr', 'kiosk_token' => 'act-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->owner->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'act-kiosk');
        $kiosk = $this->getJson('/api/user/activity')->assertOk()->assertJsonCount(1, 'events');
        foreach (['cashout', 'payout', 'destination', 'claim', 'amount_sen', 'ewallet', 'provenance', 'due_at'] as $field) $this->assertStringNotContainsString($field, $kiosk->getContent());
        $this->getJson('/api/user/activity?kind=cashout')->assertForbidden();
        $this->getJson('/api/user/redemptions')->assertForbidden();
        $this->getJson('/api/user/activity?kind=rewards')->assertOk()->assertJsonCount(0, 'events');
    }

    public function test_activity_requires_authentication(): void
    {
        auth()->forgetGuards();
        $this->getJson('/api/user/activity')->assertUnauthorized();
    }

    public function test_cursor_binding_and_voucher_allowlist_on_kiosk(): void
    {
        $this->realOwner();
        for ($i = 0; $i < 21; $i++) $this->adjustment('2026-12-03 00:00:00');
        $query = ['from' => '2026-12-03', 'to' => '2026-12-03'];
        $cursor = $this->getJson('/api/user/activity?'.http_build_query($query))->assertOk()->json('next_cursor');
        $second = $this->getJson('/api/user/activity?'.http_build_query($query + ['cursor' => $cursor]))->assertOk()->assertJsonCount(1, 'events');
        $this->assertSame('2026-12-02T16:00:00Z', $second->json('events.0.occurred_at'));
        foreach ([['from' => '2026-12-02'], ['to' => '2026-12-04'], ['material' => 'paper']] as $changed) {
            $this->getJson('/api/user/activity?'.http_build_query(array_replace($query, $changed, ['cursor' => $cursor])))->assertUnprocessable();
        }
        $this->owner->forceFill(['account_role' => 'demo'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
        $this->getJson('/api/user/activity?'.http_build_query($query + ['cursor' => $cursor]))->assertUnprocessable();
        $this->realOwner();
        $voucher = $this->realRedemption(['user_id' => $this->owner->id, 'reward_name' => 'Voucher', 'voucher_code' => 'ACT-SAFE', 'points_spent' => 10,
            'claim_token' => 'VOUCHER-PRIVATE', 'ewallet_account' => '60123456789', 'payout_reference' => 'NOT-A-PAYOUT', 'reconciliation_note' => 'INTERNAL']);
        $machine = RvmMachine::create(['machine_code' => 'ACT-CURSOR-KIOSK', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'cursor-qr', 'kiosk_token' => 'cursor-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->owner->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'cursor-kiosk');
        $this->getJson('/api/user/activity?'.http_build_query($query + ['cursor' => $cursor]))->assertUnprocessable();
        $res = $this->getJson('/api/user/activity?kind=redemption')->assertOk()->assertJsonCount(1, 'events')->assertJsonPath('events.0.item.voucher_code', 'ACT-SAFE');
        foreach (['claim', 'payout', 'ewallet', 'destination', 'reconciliation', 'VOUCHER-PRIVATE', '60123456789', 'NOT-A-PAYOUT', 'INTERNAL'] as $field) $this->assertStringNotContainsString($field, $res->getContent());
    }

    public function test_refunds_remain_distinct_and_class_scoped(): void
    {
        $this->realOwner();
        $history = $this->adjustment('2026-12-03 00:00:00', ['type' => 'refund', 'points_change' => 500]);
        $cash = $this->row(false, ['refund_points_history_id' => $history->id, 'payout_status' => 'rejected', 'refunded_at' => now()]);
        $foreign = $this->adjustment('2026-12-03 00:00:00', ['type' => 'refund']);
        $this->row(true, ['refund_points_history_id' => $foreign->id]);
        $this->getJson('/api/user/activity?kind=rewards')->assertOk()->assertJsonCount(2, 'events');
        $refund = $this->getJson('/api/user/activity?from=2026-12-03&kind=rewards')->assertOk()->assertJsonCount(1, 'events')->json('events.0');
        $this->assertSame('refund-'.$history->id, $refund['id']);
        $this->assertSame(500, $refund['points']);
        $this->assertSame(['description'], array_keys($refund['item']));
        $this->assertSame(500, $cash->points_spent);
    }

    public function test_material_sources_classification_and_source_wide_demo_dedup(): void
    {
        config(['platform.enabled' => true]);
        $this->withHeader('X-Platform', '1');
        $this->realOwner();
        $machine = RvmMachine::create(['machine_code' => 'ACT-ORIGIN', 'name' => 'Origin', 'location_name' => 'Lobby', 'status' => 'active']);
        $session = RecyclingSession::create(['user_id' => $this->owner->id, 'machine_id' => $machine->id, 'session_code' => 'ACT-ORIGIN-SESSION',
            'status' => 'completed', 'started_at' => '2026-12-03 00:00:00']);
        $tx = Transaction::create(['user_id' => $this->owner->id, 'machine_id' => $machine->id, 'session_id' => $session->id, 'material_selected' => 'aluminum', 'is_valid' => true]);
        $item = $this->adjustment('2026-12-03 00:00:00', ['transaction_id' => $tx->id, 'points_change' => 7]);
        $batch = new \App\Models\CompactorBatch();
        $batch->forceFill(['user_id' => $this->owner->id, 'machine_id' => $machine->id, 'plastic_count' => 2, 'aluminum_count' => 1,
            'non_target_count' => 0, 'points_earned' => 6, 'carbon_kg' => 0, 'is_demo' => false])->save();
        // The creating hook snapshots the machine; explicitly reload the persisted source.
        $batch = $batch->fresh();
        $platform = $this->adjustment('2026-12-03 00:00:00', ['source' => 'compactor', 'source_id' => $batch->id]);
        $this->getJson('/api/user/activity?kind=recycling&material=aluminum')->assertOk()->assertJsonCount(2, 'events');
        $this->annotate($tx, 'quarantine');
        $this->getJson('/api/user/activity?kind=recycling&material=aluminum')->assertOk()->assertJsonCount(1, 'events')->assertJsonPath('events.0.id', 'compactor-'.$platform->id);
        $this->annotate($batch, 'quarantine');
        $this->getJson('/api/user/activity?kind=recycling&material=aluminum')->assertOk()->assertJsonCount(0, 'events');
        $machine->forceFill(['is_demo' => true])->save();
        $demoSession = RecyclingSession::create(['user_id' => $this->owner->id, 'machine_id' => $machine->id, 'session_code' => 'DEMO-ACT-11B',
            'status' => 'completed', 'started_at' => '2026-12-03 00:00:00', 'total_items' => 1]);
        $demoSession->forceFill(['credit_currency' => 'demo', 'demo_points_earned' => 9])->save();
        $capture = \App\Models\SessionItem::create(['session_id' => $demoSession->id, 'machine_id' => $machine->id,
            'user_id' => $this->owner->id, 'status' => 'credited', 'material' => 'paper', 'simulated_points' => 9]);
        $demoTx = Transaction::create(['user_id' => $this->owner->id, 'session_id' => $demoSession->id, 'machine_id' => $machine->id, 'item_id' => $capture->id,
            'material_selected' => 'paper', 'is_valid' => true]);
        $demoCash = $this->row(true);
        $this->owner->forceFill(['account_role' => 'demo'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
        foreach (['session_item' => $capture->id, 'cashout' => $demoCash->id, 'voucher' => 999] as $source => $sourceId) {
            $h = new DemoPointsHistory(); $h->forceFill(['user_id' => $this->owner->id, 'points_change' => $source === 'session_item' ? 9 : -500,
                'balance_after' => 100, 'source_kind' => $source, 'source_id' => $sourceId, 'event_key' => 'act-'.$source,
                'type' => $source === 'session_item' ? 'earned' : 'redeemed', 'created_at' => '2026-12-04 12:00:00'])->save();
        }
        $this->getJson('/api/user/activity?kind=recycling&material=paper')->assertOk()->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.id', 'session-'.$demoSession->id)->assertJsonPath('events.0.points', 9);
        $this->getJson('/api/user/activity?from=2026-12-04')->assertOk()->assertJsonCount(0, 'events');
    }
}
