<?php

namespace Tests\Feature\CashOut;

use App\Models\RewardRedemption;
use App\Services\CashOut\CashOutService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class CashOutHistoryTest extends SimulatedCashOutTestCase
{
    private function dated(string $date, ?bool $demo = true, array $extra = []): RewardRedemption
    {
        $row = $this->row($demo, $extra);
        DB::table('reward_redemptions')->where('id', $row->id)->update(['created_at' => $date]);
        return $row->fresh();
    }

    public function test_cashout_history_myt_bounds(): void
    {
        $before = $this->dated('2026-12-02 23:59:59');
        $start = $this->dated('2026-12-03 00:00:00');
        $end = $this->dated('2026-12-03 23:59:59');
        $after = $this->dated('2026-12-04 00:00:00');
        $this->assertSame('2026-12-03 00:00:00', $start->created_at->format('Y-m-d H:i:s'));
        $ids = fn ($q) => array_column($this->getJson('/api/user/redemptions'.$q)->assertOk()->json('redemptions'), 'id');
        $this->assertSame([$end->id, $start->id], $ids('?from=2026-12-03&to=2026-12-03'));
        $this->assertSame([$after->id, $end->id, $start->id], $ids('?from=2026-12-03'));
        $this->assertSame([$end->id, $start->id, $before->id], $ids('?to=2026-12-03'));
        $this->assertSame([$after->id, $end->id, $start->id, $before->id], $ids('?from=&to='));
        $this->assertSame($ids(''), $ids('?from=&to='));
        $this->assertSame([$end->id, $start->id], app(CashOutService::class)->history($this->owner, '2026-12-03', '2026-12-03')->pluck('id')->all());
    }

    public function test_cashout_history_invalid_reversed_and_empty(): void
    {
        $this->dated('2026-12-03 12:00:00');
        $before = DB::table('reward_redemptions')->get()->toJson();
        foreach (['from=2026-02-30', 'to=garbage', 'from=2026-1-01', 'from=2026-12-04&to=2026-12-03', 'to[]=2026-12-03'] as $q) {
            $this->getJson('/api/user/redemptions?'.$q)->assertUnprocessable();
        }
        $this->getJson('/api/user/redemptions?from=2027-01-01')->assertOk()->assertExactJson(['success' => true, 'redemptions' => []]);
        $this->assertSame($before, DB::table('reward_redemptions')->get()->toJson());
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('demo_points_history', 0);
        $this->assertDatabaseCount('cash_out_notifications', 0);
    }

    public function test_cashout_history_projection_and_access(): void
    {
        $real = $this->dated('2026-12-03 12:00:00', false, ['destination_type' => 'bank', 'bank_code' => 'maybank',
            'ewallet_provider' => 'Maybank', 'ewallet_account' => '701234564821', 'payout_status' => 'paid',
            'claimed_at' => now(), 'paid_at' => now(), 'refunded_at' => now(), 'payout_reference' => 'REF-11A']);
        $demo1 = $this->dated('2026-12-03 12:00:00');
        $demo2 = $this->dated('2026-12-03 12:00:00');
        $this->dated('2026-12-03 12:00:00', true, ['user_id' => $this->admin->id]);
        $this->dated('2026-12-03 12:00:00', null);
        $quarantine = $this->dated('2026-12-03 12:00:00', false);
        $this->annotate($quarantine, 'quarantine');
        $url = '/api/user/redemptions?from=2026-12-03&to=2026-12-03';
        $res = $this->getJson($url)->assertOk()->assertJsonCount(2, 'redemptions')
            ->assertJsonPath('redemptions.0.id', $demo2->id)->assertJsonPath('redemptions.1.id', $demo1->id)
            ->assertJsonPath('redemptions.0.simulated', true);
        $this->owner->forceFill(['account_role' => 'user'])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
        $res = $this->getJson($url)->assertOk()->assertJsonCount(1, 'redemptions')->assertJsonPath('redemptions.0.id', $real->id)
            ->assertJsonPath('redemptions.0.simulated', false)->assertJsonPath('redemptions.0.destination.bank_code', 'maybank')
            ->assertJsonPath('redemptions.0.payout_reference', 'REF-11A')->assertJsonPath('redemptions.0.provenance', 'live');
        $row = $res->json('redemptions.0');
        foreach (['claimed_at','refunded_at','paid_at','due_at','created_at','status','amount_sen','points_spent'] as $key) $this->assertNotNull($row[$key]);
        $this->assertStringContainsString('4821', $row['destination']['masked']);
        $this->assertStringNotContainsString('701234564821', $res->getContent());
        $machine = \App\Models\RvmMachine::create(['machine_code' => 'HISTORY-11A', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        \App\Models\QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'history-qr', 'kiosk_token' => 'history-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->owner->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'history-kiosk');
        $this->getJson($url)->assertForbidden();
    }

    public function test_cashout_history_requires_authentication_with_dates(): void
    {
        auth()->forgetGuards();
        $this->getJson('/api/user/redemptions?from=2026-12-03')->assertUnauthorized();
    }
}
