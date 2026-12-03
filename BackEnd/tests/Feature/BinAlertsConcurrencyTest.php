<?php
namespace Tests\Feature;

use App\Models\{RvmMachine, User};
use App\Services\{BinAlerts, DemoDataGenerator};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class BinAlertsConcurrencyTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    public function test_scoped_capacity_races_with_committed_peer(): void
    {
        $this->assertSame('127.0.0.1',config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
        $admin=User::create(['name'=>'Capacity actor','email'=>'capacity-peer@test.local','role'=>'admin']);
        Sanctum::actingAs($admin);
        $machine=RvmMachine::create(['machine_code'=>'DEMO-CAPACITY-PEER','name'=>'Retained peer','location_name'=>'Lobby','is_demo'=>true]);
        DB::table('demo_source_keys')->insert(['source_key'=>'task16-peer','run_id'=>1,'entity_type'=>'rvm_machines','entity_id'=>$machine->id]);
        $this->afterStaleSnapshot(function ($peer) use ($machine) {
            $peer->table('rvm_machines')->where('id',$machine->id)->update(['plastic_level'=>80]);
            $episode=$peer->table('bin_alert_episodes')->insertGetId(['machine_id'=>$machine->id,'material'=>'plastic','highest_band'=>80,'opened_at'=>now()->utc()]);
            $peer->table('bin_alert_states')->insert(['machine_id'=>$machine->id,'material'=>'plastic','current_episode_id'=>$episode]);
        }, function () use ($machine) {
            app(DemoDataGenerator::class)->purge();
            $this->assertNotNull(RvmMachine::whereKey($machine->id)->lockForUpdate()->first());
            app(BinAlerts::class)->evaluate($machine); // locked read must not create a duplicate episode
            $this->assertSame(1,DB::table('bin_alert_episodes')->where('machine_id',$machine->id)->lockForUpdate()->get()->count());
        });
        // Ack and reset recheck current role/audience after a peer changes them.
        app(BinAlerts::class)->evaluate($machine->fresh());
        $id=DB::table('bin_alert_episodes')->where('machine_id',$machine->id)->value('id');
        $this->afterStaleSnapshot(function ($peer) use ($admin) {
            $peer->table('users')->where('id',$admin->id)->update(['role'=>'user','account_role'=>'user']);
        }, function () use ($id) {
            $this->postJson('/api/admin/bin-alerts/'.$id.'/ack',['scope'=>'demo'])->assertForbidden();
        });
        User::whereKey($admin->id)->update(['role'=>'admin','account_role'=>'admin']);
        Sanctum::actingAs($admin->fresh());
        $this->afterStaleSnapshot(function ($peer) use ($machine) {
            $peer->table('rvm_machines')->where('id',$machine->id)->update(['is_demo'=>false]);
        }, function () use ($machine) {
            $this->postJson('/api/admin/machines/'.$machine->id.'/bins/reset',['scope'=>'demo','materials'=>['plastic']])->assertNotFound();
            $this->assertEquals(80,RvmMachine::whereKey($machine->id)->lockForUpdate()->value('plastic_level'));
        });
    }
}
