<?php
namespace Tests\Feature;

use App\Models\{RvmMachine, User};
use App\Services\{BinAlerts, DemoDataGenerator};
use App\Services\CashOut\CashOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DurableRecordRetentionTest extends TestCase
{
    use RefreshDatabase;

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
