<?php

namespace Tests\Feature\DemoRole;

use App\Models\{User, RvmMachine, RecyclingSession, Transaction, PointsHistory, DemoPointsHistory, RewardRedemption, CompactorBatch, ComposterDeposit};
use App\Support\ReportingScope;
use Illuminate\Support\Facades\{Cache, DB};
use Laravel\Sanctum\Sanctum;

class PublicReportingScopeTest extends ReportingTestCase
{
    public function test_public_totals_real_and_personal_totals_follow_viewer(): void
    {
        $user = $this->member();
        $demo = $this->member('demo');
        $this->activity($user, 'real');
        $this->activity(null, 'real', 'aluminum');
        $this->activity($demo, 'real', 'paper'); // origin survives conversion
        $this->activity($user, 'demo');
        $this->activity($demo, 'demo', 'aluminum');
        $this->activity($user, 'prefix');
        foreach ([false, true] as $isDemo) {
            $machine = RvmMachine::create(['machine_code' => uniqid('COMPACT-'), 'name' => 'Compactor', 'machine_type' => 'compactor']);
            CompactorBatch::create(['machine_id' => $machine->id, 'user_id' => $user->id,
                'plastic_count' => 1, 'aluminum_count' => 0, 'non_target_count' => 0,
                'points_earned' => 0, 'carbon_kg' => $isDemo ? 9 : 2, 'is_demo' => $isDemo]);
            ComposterDeposit::create(['machine_id' => $machine->id, 'user_id' => $user->id,
                'weight_kg' => 1, 'points_earned' => 0, 'carbon_kg' => $isDemo ? 8 : 3, 'is_demo' => $isDemo]);
        }
        Cache::put('rvm:public_stats', ['items_recycled' => 999], 300);
        Cache::put('platform:public_stats', ['carbon_saved_kg' => 999], 300);
        $this->getJson('/api/stats/public?scope=demo')->assertOk()->assertJsonPath('stats.items_recycled', 3);
        $this->getJson('/api/platform/stats?scope=demo')->assertOk()->assertJsonPath('stats.carbon_saved_kg', 5.248)
            ->assertJsonPath('stats.month.carbon_by_machine_kg.compactor', 2);
        Sanctum::actingAs($user);
        $this->getJson('/api/user/account-summary?platform=1&scope=demo')->assertOk()
            ->assertJsonPath('summary.items_recycled', 1)->assertJsonPath('summary.carbon_saved_kg', 5.012)
            ->assertJsonPath('summary.earned_this_month', 10);
        $this->getJson('/api/user/points-history?platform=1')->assertOk()->assertJsonPath('history.total', 1);
        $this->getJson('/api/user/sessions')->assertOk()->assertJsonPath('sessions.total', 1);
        Sanctum::actingAs($demo);
        DemoPointsHistory::forceCreate(['user_id' => $demo->id, 'points_change' => 75, 'balance_after' => 75,
            'type' => 'earned', 'source_kind' => 'item', 'event_key' => 'report-demo']);
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.items_recycled', 1)
            ->assertJsonPath('summary.total_points', null)->assertJsonPath('summary.display_points', 75)
            ->assertJsonPath('summary.earned_this_month', 75)->assertJsonPath('summary.currency', 'demo');
        $this->getJson('/api/user/points-history')->assertOk()->assertJsonPath('history.total', 1)
            ->assertJsonPath('history.data.0.points_change', 75);
        $this->getJson('/api/user/sessions')->assertOk()->assertJsonPath('sessions.total', 1);
    }

    public function test_converted_account_summary_before_and_after_both_transitions(): void
    {
        $user = $this->member();
        $this->activity($user, 'real');
        $this->activity($user, 'demo');
        $this->voucher($user, false, 'REAL-COFFEE');
        $this->voucher($user, true, 'DEMO-COFFEE');
        $this->voucher($user, null, 'UNKNOWN-COFFEE');
        Sanctum::actingAs($user);
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.display_points', 400)
            ->assertJsonPath('summary.active_vouchers', 1)->assertJsonPath('summary.earned_this_month', 10);
        $user->forceFill(['account_role' => 'demo'])->save();
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.total_points', null)
            ->assertJsonPath('summary.display_points', 75)->assertJsonPath('summary.rm_label', 'Simulated RM')
            ->assertJsonPath('summary.impact_label', 'estimated')->assertJsonPath('summary.active_vouchers', 1)
            ->assertJsonPath('summary.earned_this_month', 0);
        $user->forceFill(['account_role' => 'user', 'demo_total_points' => 0])->save();
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.total_points', 400)
            ->assertJsonPath('summary.display_points', 400)->assertJsonPath('summary.impact_label', 'actual')
            ->assertJsonPath('summary.earned_this_month', 10);
    }

    public function test_summary_keeps_existing_keys_for_real_users(): void
    {
        Sanctum::actingAs($this->member());
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonStructure(['summary' => [
            'total_points', 'items_recycled', 'carbon_saved_kg', 'earned_this_month', 'redeemed_this_month',
            'active_vouchers', 'currency', 'display_points', 'rm_label', 'impact_label',
        ]])->assertJsonPath('summary.currency', 'real')->assertJsonPath('summary.rm_label', 'RM');
    }

    public function test_month_sums_use_separate_ledgers_and_demo_history_paginates(): void
    {
        $user = $this->member('demo');
        PointsHistory::create(['user_id' => $user->id, 'points_change' => 999, 'balance_after' => 999, 'type' => 'earned']);
        foreach ([20, -5, 100] as $i => $delta) {
            DemoPointsHistory::forceCreate(['user_id' => $user->id, 'points_change' => $delta, 'balance_after' => 75,
                'type' => $delta > 0 ? 'earned' : 'redeemed', 'source_kind' => 'item', 'event_key' => 'month-'.$i,
                'created_at' => $i === 2 ? now()->startOfMonth()->subDay() : now()]);
        }
        Sanctum::actingAs($user);
        $this->getJson('/api/user/account-summary')->assertOk()->assertJsonPath('summary.earned_this_month', 20)
            ->assertJsonPath('summary.redeemed_this_month', 5);
        for ($i = 0; $i < 20; $i++) DemoPointsHistory::forceCreate(['user_id' => $user->id,
            'points_change' => 1, 'balance_after' => 75, 'type' => 'earned', 'source_kind' => 'item', 'event_key' => 'page-'.$i]);
        $this->getJson('/api/user/points-history?page=2')->assertOk()->assertJsonPath('history.total', 23)
            ->assertJsonCount(3, 'history.data')->assertJsonPath('history.data.0.points_change', -5);
    }

    public function test_sql_classification_agrees_with_record_class_and_latest_evidence(): void
    {
        $user = $this->member();
        $real = $this->activity($user, 'real');
        $annotated = $this->activity($user, 'real');
        $manifest = $this->activity($user, 'real');
        $prefix = $this->activity($user, 'prefix');
        foreach (['transactions' => $annotated->id, 'recycling_sessions' => $annotated->session_id] as $entity => $id) {
            foreach ([1 => 'real', 2 => 'quarantine'] as $revision => $class) DB::table('demo_data_annotations')->insert([
                'entity_type' => $entity, 'entity_id' => $id, 'revision' => $revision, 'classification' => $class, 'reason' => 'Review']);
        }
        DB::table('demo_source_keys')->insert(['source_key' => 'report-manifest', 'run_id' => 1,
            'entity_type' => 'recycling_sessions', 'entity_id' => $manifest->session_id]);
        foreach ([[$real, 'real'], [$annotated, 'quarantine'], [$manifest, 'demo'], [$prefix, 'demo']] as [$tx, $expected]) {
            $this->assertSame($expected, \App\Support\RecordClass::ofTransaction($tx));
            $this->assertSame($expected, \App\Support\RecordClass::ofSession($tx->session));
            foreach (['real', 'demo', 'quarantine'] as $scope) {
                $this->assertSame($expected === $scope, ReportingScope::transactions(Transaction::whereKey($tx->id), $scope)->exists());
                $this->assertSame($expected === $scope, ReportingScope::sessions(RecyclingSession::whereKey($tx->session_id), $scope)->exists());
            }
        }
        $this->getJson('/api/stats/public')->assertOk()->assertJsonPath('stats.items_recycled', 1);
    }
}
