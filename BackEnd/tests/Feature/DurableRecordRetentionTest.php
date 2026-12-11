<?php

namespace Tests\Feature;

use App\Models\{AppSetting, RvmMachine, User};
use App\Services\{BinAlerts, DemoDataGenerator, PointAdjustment};
use App\Services\CashOut\CashOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DurableRecordRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_adjustment_retention(): void
    {
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
        $actor = User::create(['name' => 'Original admin', 'email' => 'retained-admin@test.local', 'role' => 'admin', 'total_points' => 0]);
        foreach (['real', 'demo'] as $currency) {
            $owner = User::create(['name' => 'Original owner', 'email' => $currency.'@test.local', 'role' => 'user', 'total_points' => 100]);
            $owner->forceFill(['account_role' => $currency === 'demo' ? 'demo' : 'user', 'demo_total_points' => 100])->save();
            app(PointAdjustment::class)->adjust($actor, $owner, $currency, 'add', 5, 'event_bonus', null, 'Private', (string) Str::uuid());
            $operation = DB::table('point_adjustment_operations')->where('user_id', $owner->id)->sole();
            app(CashOutService::class)->deleteUser($owner);
            $this->assertDatabaseHas('point_adjustment_operations', ['id' => $operation->id, 'user_id' => null, 'original_user_id' => $owner->id]);
            $this->assertDatabaseHas('point_notices', ['user_id' => null, 'original_user_id' => $owner->id, 'points' => 5]);
            $this->assertDatabaseHas($operation->ledger_table, ['id' => $operation->ledger_id, 'points_change' => 5]);
        }
        app(CashOutService::class)->deleteUser($actor);
        $this->assertSame(2, DB::table('point_adjustment_operations')->whereNull('actor_id')->where('original_actor_id', $actor->id)->count());
        $this->assertSame(2, DB::table('operational_audit_logs')->where('actor_id', $actor->id)->count());

        // A generated graph may never purge durable proof, even if manifests claim every row.
        $generated = User::create(['name' => 'Generated', 'email' => 'generated-retained@test.local', 'role' => 'user', 'total_points' => 0]);
        $generated->forceFill(['account_role' => 'demo', 'demo_total_points' => 10])->save();
        $admin = User::create(['name' => 'Admin', 'email' => 'second-admin@test.local', 'role' => 'admin', 'total_points' => 0]);
        app(PointAdjustment::class)->adjust($admin, $generated, 'demo', 'add', 5, null, null, null, (string) Str::uuid());
        foreach (['users' => $generated->id, 'demo_points_history' => DB::table('demo_points_history')->max('id'),
            'point_adjustment_operations' => DB::table('point_adjustment_operations')->max('id'),
            'point_notices' => DB::table('point_notices')->max('id')] as $table => $id) {
            DB::table('demo_source_keys')->insert(['source_key' => 'retention:'.$table, 'run_id' => 1,
                'entity_type' => $table, 'entity_id' => $id, 'created_at' => now()]);
        }
        $before = DB::table('point_adjustment_operations')->get()->toJson();
        app(DemoDataGenerator::class)->purge();
        app(DemoDataGenerator::class)->purge();
        $this->assertNotNull($generated->fresh());
        $this->assertSame($before, DB::table('point_adjustment_operations')->get()->toJson());
        $this->assertDatabaseCount('point_notices', 3);
        $this->assertSame(4, DB::table('demo_source_keys')->where('source_key', 'like', 'retention:%')->whereNotNull('entity_id')->count());
    }

    public function test_unresolved_point_operation_blocks_actor_and_owner_deletion(): void
    {
        $actor = User::create(['name' => 'Admin', 'email' => 'unresolved-admin@test.local', 'role' => 'admin']);
        $owner = User::create(['name' => 'Owner', 'email' => 'unresolved-owner@test.local', 'role' => 'user']);
        DB::table('point_adjustment_operations')->insert(['request_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('b', 64),
            'operation_type' => 'adjust', 'actor_id' => $actor->id, 'user_id' => $owner->id, 'original_actor_id' => $actor->id,
            'original_user_id' => $owner->id, 'currency' => 'real', 'direction' => 'add', 'amount' => 5]);
        foreach ([$actor, $owner] as $user) {
            try { app(CashOutService::class)->deleteUser($user); $this->fail('Unresolved point proof must block deletion'); }
            catch (\App\Services\CashOut\CashOutException $e) { $this->assertSame('point_operation_unresolved', $e->errorCode); }
            $this->assertNotNull($user->fresh());
        }
    }

    public function test_alert_retention_matrix(): void
    {
        $this->assertSame('127.0.0.1',config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
        Http::preventStrayRequests();
        $admin=User::create(['name'=>'Retained actor','email'=>'retained-alert@test.local','role'=>'admin']);
        Sanctum::actingAs($admin);
        $machine=RvmMachine::create(['machine_code'=>'RETAIN-ALERT','name'=>'Retained alerts','location_name'=>'Lobby','plastic_level'=>80]);
        app(BinAlerts::class)->evaluate($machine);
        $id=DB::table('bin_alert_episodes')->sole()->id;
        $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'real'])->assertOk();
        $this->deleteJson('/api/admin/machines/'.$machine->id)->assertConflict();
        app(CashOutService::class)->deleteUser($admin);
        $this->assertDatabaseHas('bin_alert_episodes',['id'=>$id,'acknowledged_by'=>null,'acknowledged_actor_id'=>$admin->id]);
        $this->assertDatabaseHas('bin_alert_notifications',['episode_id'=>$id,'status'=>'cancelled']);
        $audit=json_decode(DB::table('operational_audit_logs')->where('action','bin_alert_acknowledged')->sole()->details,true);
        $this->assertSame($admin->id,$audit['original_actor_id']);
        $this->assertSame($id,$audit['extra']['episode_id']);
        // Generated ownership must not override alert retention, even after terminal reset.
        $demo=RvmMachine::create(['machine_code'=>'DEMO-RETAIN-ALERT','name'=>'Generated alert','location_name'=>'Lobby','is_demo'=>true,'plastic_level'=>80]);
        DB::table('demo_source_keys')->insert(['run_id'=>1,'entity_type'=>'rvm_machines','source_key'=>'task16-retain-machine','entity_id'=>$demo->id]);
        app(BinAlerts::class)->evaluate($demo);
        app(DemoDataGenerator::class)->purge();
        app(DemoDataGenerator::class)->purge();
        $this->assertDatabaseHas('rvm_machines',['id'=>$demo->id]);
        $this->assertDatabaseHas('demo_source_keys',['entity_type'=>'rvm_machines','entity_id'=>$demo->id]);
        $this->assertDatabaseCount('bin_alert_episodes',2);
    }
}
