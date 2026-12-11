<?php

namespace Tests\Feature;

use App\Models\{AppSetting, DemoPointsHistory, PointNotice, PointsHistory, QrSession, RvmMachine, User};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\SimulatedCashOutTestCase;

class PointNoticesTest extends SimulatedCashOutTestCase
{
    private function asOwner(string $role): void
    {
        $this->owner->forceFill(['account_role' => $role])->save();
        Sanctum::actingAs($this->owner->fresh(), ['*']);
    }

    private function adjust(string $currency, array $extra = []): array
    {
        Sanctum::actingAs($this->admin, ['*']);
        return $this->postJson('/api/admin/users/'.$this->owner->id.'/points/adjust', $extra + [
            'request_key' => (string) Str::uuid(), 'currency' => $currency,
            'direction' => 'add', 'amount' => 50,
        ])->assertOk()->json('notice');
    }

    private function assertPrivateAbsent($response): void
    {
        foreach (['internal_note', 'STAFF-ONLY-13B', 'payload_hash', 'request_key', 'original_user_id', 'original_actor_id'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_scoped_seen_and_durable_activity_reasons(): void
    {
        $this->asOwner('user');
        $real = $this->adjust('real', ['direction' => 'remove', 'amount' => 30,
            'reason_code' => 'other', 'reason_text' => 'Duplicate credit', 'internal_note' => 'STAFF-ONLY-13B']);
        $bonus = $this->adjust('real', ['reason_code' => 'event_bonus']);
        $legacyReal = PointsHistory::create(['user_id' => $this->owner->id, 'points_change' => 3,
            'balance_after' => 7023, 'type' => 'earned', 'description' => 'Legacy adjustment']);

        $this->asOwner('demo');
        $demo = $this->adjust('demo', ['direction' => 'remove', 'amount' => 40,
            'reason_code' => 'misuse', 'internal_note' => 'STAFF-ONLY-13B']);
        $addition = $this->adjust('demo');
        Sanctum::actingAs($this->admin, ['*']);
        $resetPayload = ['request_key' => (string) Str::uuid()];
        $this->postJson('/api/admin/demo/reset-points', $resetPayload)->assertOk()->assertJsonPath('reset_accounts', 1);
        $this->postJson('/api/admin/demo/reset-points', $resetPayload)->assertOk()->assertJsonPath('reset_accounts', 1);
        $reset = PointNotice::where('reason_code', 'demo_reset')->firstOrFail()->toArray();
        $legacyDemo = new DemoPointsHistory();
        $legacyDemo->forceFill(['user_id' => $this->owner->id, 'type' => 'adjustment', 'points_change' => 2,
            'balance_after' => 2, 'source_kind' => 'admin_adjustment', 'source_id' => $this->admin->id,
            'event_key' => 'legacy-13b'])->save();
        $foreign = PointNotice::create(['user_id' => $this->admin->id, 'original_user_id' => $this->admin->id,
            'currency' => 'demo', 'ledger_table' => 'demo_points_history', 'ledger_id' => 999999,
            'direction' => 'add', 'points' => 9, 'balance_after' => 9]);
        $this->assertDatabaseCount('point_notices', 6);
        $this->assertSame(5, DB::table('point_notices')->where('user_id', $this->owner->id)
            ->select('ledger_table', 'ledger_id')->distinct()->get()->count());

        $this->asOwner('demo');
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => true]]);
        $unseen = $this->getJson('/api/user/point-notices')->assertOk()->assertJsonCount(3, 'notices');
        $this->assertEqualsCanonicalizing([$demo['id'], $addition['id'], $reset['id']], array_column($unseen->json('notices'), 'id'));
        $this->assertSame('demo', $unseen->json('notices.0.currency'));
        $this->assertPrivateAbsent($unseen);
        $this->assertSame(0, PointNotice::whereNotNull('seen_at')->count(), 'Reading must not acknowledge notices.');
        $seenPayload = ['ids' => [$demo['id'], $reset['id'], $real['id'], $foreign->id, 9999999]];
        $this->postJson('/api/user/point-notices/seen', $seenPayload)->assertOk()->assertJsonPath('success', true);
        $seenAt = PointNotice::findOrFail($demo['id'])->seen_at->toISOString();
        Carbon::setTestNow(now()->addMinute());
        $this->postJson('/api/user/point-notices/seen', $seenPayload)->assertOk();
        $this->assertSame($seenAt, PointNotice::findOrFail($demo['id'])->seen_at->toISOString());
        $this->assertNull(PointNotice::findOrFail($real['id'])->seen_at);
        $this->assertNull($foreign->fresh()->seen_at);
        $this->getJson('/api/user/point-notices')->assertOk()->assertJsonCount(1, 'notices')->assertJsonPath('notices.0.id', $addition['id']);

        foreach (['demo', 'real'] as $currency) {
            $this->asOwner($currency === 'demo' ? 'demo' : 'user');
            $notices = $currency === 'demo' ? [$demo, $addition, $reset] : [$real, $bonus];
            $legacy = $currency === 'demo' ? $legacyDemo : $legacyReal;
            $this->postJson('/api/user/point-notices/seen', ['ids' => array_column($notices, 'id')])->assertOk();
            $this->getJson('/api/user/point-notices')->assertOk()->assertJsonCount(0, 'notices');
            $timeline = $this->getJson('/api/user/activity?kind=adjustment')->assertOk();
            $history = $this->getJson('/api/user/points-history')->assertOk();
            $events = collect($timeline->json('events'))->keyBy('id');
            $rows = collect($history->json('history.data'))->keyBy('id');
            $this->assertCount(count($notices) + 1, $events);
            foreach ($notices as $notice) {
                $reason = ['code' => $notice['reason_code'], 'text' => $notice['reason_text']];
                $id = $notice['ledger_id'];
                $this->assertSame($reason, $events['adjustment-'.$id]['public_reason']);
                $this->assertSame($reason, $rows[$id]['public_reason']);
            }
            $this->assertNull($events['adjustment-'.$legacy->id]['public_reason']);
            $this->assertNull($rows[$legacy->id]['public_reason']);
            $this->assertSame($currency === 'real' ? 'Legacy adjustment' : __('messages.history_demo_points'), $rows[$legacy->id]['description']);
            $this->assertPrivateAbsent($timeline);
            $this->assertPrivateAbsent($history);
        }
    }

    public function test_notice_authentication_kiosk_and_validation(): void
    {
        $this->asOwner('demo');
        $notice = $this->adjust('demo', ['reason_code' => 'event_bonus']);
        $this->asOwner('demo');
        foreach ([[], ['ids' => null], ['ids' => []], ['ids' => '1'], ['ids' => [0]], ['ids' => [-1]],
            ['ids' => ['bad']], ['ids' => [[1]]], ['ids' => [$notice['id']], 'user_id' => $this->admin->id]] as $invalid) {
            $this->postJson('/api/user/point-notices/seen', $invalid)->assertUnprocessable();
        }
        $this->assertNull(PointNotice::findOrFail($notice['id'])->seen_at);
        auth()->forgetGuards();
        $this->getJson('/api/user/point-notices')->assertUnauthorized();
        $this->postJson('/api/user/point-notices/seen', ['ids' => [$notice['id']]])->assertUnauthorized();
        $machine = RvmMachine::create(['machine_code' => 'NOTICE-KIOSK', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'notice-qr', 'kiosk_token' => 'notice-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->owner->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'notice-kiosk');
        $this->getJson('/api/user/point-notices')->assertForbidden();
        $this->postJson('/api/user/point-notices/seen', ['ids' => [$notice['id']]])->assertForbidden();
        $this->assertNull(PointNotice::findOrFail($notice['id'])->seen_at);
    }

    public function test_reason_join_requires_owner_currency_and_ledger_identity(): void
    {
        $this->asOwner('user');
        $ledger = PointsHistory::create(['user_id' => $this->owner->id, 'points_change' => 5,
            'balance_after' => 7005, 'type' => 'earned', 'description' => 'Legacy real']);
        $bad = PointNotice::create(['user_id' => $this->admin->id, 'original_user_id' => $this->admin->id,
            'currency' => 'real', 'ledger_table' => 'points_history', 'ledger_id' => $ledger->id,
            'direction' => 'add', 'points' => 5, 'balance_after' => 7005, 'reason_code' => 'other', 'reason_text' => 'Foreign reason']);
        foreach ([['user_id' => $this->admin->id], ['user_id' => $this->owner->id, 'currency' => 'demo'],
            ['currency' => 'real', 'ledger_table' => 'demo_points_history']] as $invalid) {
            $bad->forceFill($invalid)->save();
            $this->getJson('/api/user/activity?kind=adjustment')->assertOk()
                ->assertJsonStructure(['events' => [['public_reason']]])->assertJsonPath('events.0.public_reason', null);
            $this->getJson('/api/user/points-history')->assertOk()
                ->assertJsonStructure(['history' => ['data' => [['public_reason']]]])->assertJsonPath('history.data.0.public_reason', null);
        }
    }

    public function test_historical_integers_remain_exact_in_notices_and_both_activity_paths(): void
    {
        $this->asOwner('demo');
        foreach (['9007199254740991' => 9007199254740991, '9007199254740992' => '9007199254740992',
            '9223372036854775807' => '9223372036854775807'] as $decimal => $expected) {
            foreach ([1, -1] as $sign) {
                $signed = $sign < 0 ? '-'.$decimal : (string) $decimal;
                $change = $sign < 0 ? (is_int($expected) ? -$expected : '-'.$expected) : $expected;
                $id = DB::table('demo_points_history')->insertGetId(['user_id' => $this->owner->id, 'type' => 'adjustment',
                    'points_change' => $signed, 'balance_after' => '18446744073709551615', 'source_kind' => 'admin_adjustment',
                    'source_id' => $this->admin->id, 'event_key' => 'huge-'.$signed, 'created_at' => now(), 'updated_at' => now()]);
                $notice = PointNotice::create(['user_id' => $this->owner->id, 'original_user_id' => $this->owner->id,
                    'currency' => 'demo', 'ledger_table' => 'demo_points_history', 'ledger_id' => $id,
                    'direction' => $sign < 0 ? 'remove' : 'add', 'points' => (string) $decimal,
                    'balance_after' => '18446744073709551615', 'reason_code' => 'demo_reset']);
                $events = collect($this->getJson('/api/user/activity?kind=adjustment')->assertOk()->json('events'))->keyBy('id');
                $rows = collect($this->getJson('/api/user/points-history')->assertOk()->json('history.data'))->keyBy('id');
                $this->assertSame($change, $events['adjustment-'.$id]['points']);
                $this->assertSame($change, $rows[$id]['points_change']);
                $this->assertSame('18446744073709551615', $rows[$id]['balance_after']);
                $delivered = collect($this->getJson('/api/user/point-notices')->assertOk()->json('notices'))->keyBy('id')[$notice->id];
                $this->assertSame($expected, $delivered['points']);
                $this->assertSame('18446744073709551615', $delivered['balance_after']);
            }
        }
    }
}
