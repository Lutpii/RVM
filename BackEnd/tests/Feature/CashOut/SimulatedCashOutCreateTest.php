<?php

namespace Tests\Feature\CashOut;

use App\Models\RewardRedemption;
use App\Models\UserPayoutAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class SimulatedCashOutCreateTest extends SimulatedCashOutTestCase
{
    public function test_demo_cash_out_debits_demo_only(): void
    {
        $input = $this->input(['is_demo' => false, 'payout_method' => 'manual']);
        $response = $this->postJson('/api/user/redeem', $input)->assertCreated()
            ->assertJsonPath('redemption.simulated', true)->assertJsonPath('demo_total_points', 1500);
        $id = $response->json('redemption.id');
        $this->assertDatabaseHas('reward_redemptions', ['id' => $id, 'is_demo' => true, 'payout_method' => 'simulated', 'amount_sen' => 500]);
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseHas('demo_points_history', ['user_id' => $this->owner->id, 'points_change' => -500,
            'balance_after' => 1500, 'event_key' => 'cashout:' . $input['operation_id'], 'source_id' => $id]);
        $this->postJson('/api/user/redeem', $input)->assertCreated()->assertJsonPath('redemption.id', $id);
        $this->assertDatabaseCount('demo_points_history', 1);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('simulated', true)->assertJsonPath('active.simulated', true);
        $this->getJson('/api/user/redemptions')->assertOk()->assertJsonPath('redemptions.0.simulated', true);
    }

    public function test_demo_owner_with_legacy_real_points_cannot_cash_out_real(): void
    {
        $this->owner->forceFill(['demo_total_points' => 0])->save();
        $this->postJson('/api/user/redeem', $this->input(['payout_method' => 'manual', 'is_demo' => false]))
            ->assertUnprocessable()->assertJsonPath('code', 'insufficient_points');
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    public function test_demo_rules_match_real_minimum_multiple_rate(): void
    {
        foreach (['demo', 'user'] as $role) {
            $this->owner->forceFill(['account_role' => $role])->save();
            $this->postJson('/api/user/redeem', $this->input(['points' => 400]))->assertUnprocessable()->assertJsonPath('code', 'min_points');
            $this->postJson('/api/user/redeem', $this->input(['points' => 550]))->assertUnprocessable()->assertJsonPath('code', 'not_multiple');
            $this->postJson('/api/user/redeem', $this->input(['settings_version' => 0]))->assertConflict()->assertJsonPath('code', 'settings_changed');
            $r = $this->postJson('/api/user/redeem', $this->input(['points' => 600]))->assertCreated()->assertJsonPath('redemption.amount_sen', 600);
            $row = RewardRedemption::findOrFail($r->json('redemption.id'));
            $this->assertEquals(['points_per_unit' => 100, 'rm_per_unit' => 1, 'version' => 1], $row->rate_snapshot);
            $this->assertSame($role === 'demo', $row->is_demo);
            $row->update(['payout_status' => 'rejected']);
        }
    }

    public function test_daily_cap_counts_same_class_only(): void
    {
        $this->row(false, ['payout_status' => 'paid', 'amount_sen' => 1000]);
        $this->row(null, ['payout_status' => 'paid', 'amount_sen' => 1000]);
        $this->row(true, ['payout_status' => 'paid', 'amount_sen' => 400]);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 600);
        $id = $this->postJson('/api/user/redeem', $this->input())->assertCreated()->json('redemption.id');
        RewardRedemption::findOrFail($id)->update(['payout_status' => 'paid']);
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'daily_limit')->assertJsonPath('remaining_sen', 100);
        $this->owner->forceFill(['account_role' => 'user'])->save();
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 0);
        $this->getJson('/api/user/redemptions')->assertOk()->assertJsonCount(1, 'redemptions')->assertJsonPath('redemptions.0.simulated', false);
    }

    public function test_demo_admission_ignores_own_and_others_non_demo_obligations(): void
    {
        foreach ([$this->owner, $this->admin] as $owner) {
            foreach ([false, null] as $demo) {
                $this->row($demo, ['user_id' => $owner->id, 'amount_sen' => 5000]);
            }
            $quarantine = $this->row(null, ['user_id' => $owner->id, 'payout_status' => 'paid', 'amount_sen' => 5000]);
            $this->annotate($quarantine, 'quarantine');
        }
        $this->row(true, ['user_id' => $this->admin->id, 'amount_sen' => 5000]);
        $this->row(true, ['payout_status' => 'paid', 'amount_sen' => 400]);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('active', null)
            ->assertJsonPath('remaining_today_sen', 600);
        $id = $this->postJson('/api/user/redeem', $this->input())->assertCreated()->json('redemption.id');
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'active_exists');
        RewardRedemption::findOrFail($id)->update(['payout_status' => 'paid']);
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()
            ->assertJsonPath('code', 'daily_limit')->assertJsonPath('remaining_sen', 100);
        $this->assertSame(7000, (int) $this->owner->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_operation_replay_across_role_change_conflicts(): void
    {
        $input = $this->input();
        $this->postJson('/api/user/redeem', $input)->assertCreated();
        $this->owner->forceFill(['account_role' => 'user'])->save();
        $this->postJson('/api/user/redeem', $input)->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('demo_points_history', 1);
    }

    public function test_legacy_real_and_annotated_rows_replay_correctly(): void
    {
        $this->owner->forceFill(['account_role' => 'user'])->save();
        $input = $this->input();
        $id = $this->postJson('/api/user/redeem', $input)->assertCreated()->json('redemption.id');
        $row = RewardRedemption::findOrFail($id);
        $row->forceFill(['is_demo' => null])->save();
        $this->postJson('/api/user/redeem', $input)->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->annotate($row, 'real');
        $this->postJson('/api/user/redeem', $input)->assertCreated()->assertJsonPath('redemption.simulated', false);
        DB::table('demo_data_annotations')->where('entity_id', $id)->update(['classification' => 'quarantine']);
        $this->postJson('/api/user/redeem', $input)->assertConflict()->assertJsonPath('code', 'operation_conflict');
        DB::table('demo_data_annotations')->where('entity_id', $id)->update(['classification' => 'demo']);
        $this->postJson('/api/user/redeem', $input)->assertConflict();
        $this->owner->forceFill(['account_role' => 'demo'])->save();
        $this->postJson('/api/user/redeem', $input)->assertCreated()->assertJsonPath('redemption.simulated', true);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertDatabaseCount('demo_points_history', 0);
    }

    public function test_saved_recipients_follow_class(): void
    {
        $real = $this->realPayoutAccount(['user_id' => $this->owner->id, 'destination_type' => 'ewallet', 'provider' => 'Boost', 'account' => '60111111111']);
        $legacy = UserPayoutAccount::create(['user_id' => $this->owner->id, 'destination_type' => 'ewallet', 'provider' => 'Boost', 'account' => '60112222222']);
        $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(0, 'accounts');
        foreach ([$real, $legacy] as $row) {
            $this->postJson('/api/user/redeem', $this->input(['payout_account_id' => $row->id]))->assertUnprocessable()->assertJsonPath('code', 'invalid_destination');
            $this->deleteJson('/api/user/payout-accounts/' . $row->id)->assertNotFound();
        }
        $saved = $this->postJson('/api/user/payout-accounts', ['destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789', 'is_demo' => false])->assertCreated()->json('account_id');
        $this->assertDatabaseHas('user_payout_accounts', ['id' => $saved, 'is_demo' => true]);
        $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(1, 'accounts')->assertJsonPath('accounts.0.simulated', true);
        $this->postJson('/api/user/redeem', $this->input(['payout_account_id' => $saved]))->assertCreated();
        $this->assertDatabaseHas('user_payout_accounts', ['id' => $real->id, 'is_demo' => false]);
        $this->deleteJson('/api/user/payout-accounts/' . $saved)->assertOk();
    }

    public function test_flag_off_blocks_new_simulated_requests(): void
    {
        $this->flag(false);
        $this->postJson('/api/user/redeem', $this->input())->assertForbidden()->assertJsonPath('code', 'demo_role_disabled');
        $this->flag(true, [$this->admin->id]);
        $this->postJson('/api/user/redeem', $this->input())->assertForbidden()->assertJsonPath('code', 'demo_role_disabled');
        $this->flag(true, [$this->owner->id]);
        $input = $this->input();
        $this->postJson('/api/user/redeem', $input)->assertCreated();
        $this->flag(false);
        $this->postJson('/api/user/redeem', $input)->assertCreated();
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('open', false);
    }

    public function test_simulated_receipt_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            $copy = trans('messages.cash_out_demo_received', [], $locale);
            $this->assertNotSame('messages.cash_out_demo_received', $copy);
            $this->assertNotSame(trans('messages.cash_out_received', [], $locale), $copy);
        }
    }

    public function test_demo_operation_id_collision_rolls_back_with_a_conflict(): void
    {
        $input = $this->input();
        $this->postJson('/api/user/redeem', $input)->assertCreated();
        $other = User::create(['name' => 'Other demo', 'email' => 'other-demo@test.local', 'role' => 'user', 'is_verified' => 1, 'total_points' => 6000]);
        $other->forceFill(['account_role' => 'demo', 'demo_total_points' => 2000])->save();
        Sanctum::actingAs($other, ['*']);
        $this->postJson('/api/user/redeem', $input)->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertDatabaseCount('demo_points_history', 1);
        $this->assertSame(2000, $other->fresh()->demo_total_points);
        $this->assertSame(6000, (int) $other->fresh()->total_points);
    }
}
