<?php

namespace Tests\Feature;

use App\Models\{RvmMachine, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class BinSimulationConcurrencyTest extends TestCase
{
    use DatabaseMigrations, EmulatesTidbSnapshot;

    public function test_settings_and_bin_audits_use_current_rows_after_peer_commit(): void
    {
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
        $actor = User::create(['name' => 'Admin', 'email' => 'bin-current@test.local', 'role' => 'admin']);
        Sanctum::actingAs($actor);
        $machine = RvmMachine::create(['machine_code' => 'CURRENT-BIN', 'name' => 'Current read', 'location_name' => 'Lobby', 'plastic_level' => 79]);
        $this->getJson('/api/admin/bin-simulation')->assertOk();
        $this->afterStaleSnapshot(function ($peer) use ($machine) {
            $peer->table('app_settings')->where('key', 'bin_simulation')->update(['value' => json_encode(['aluminum' => 0.3, 'plastic' => 1.25, 'paper' => 0.75])]);
            $peer->table('rvm_machines')->where('id', $machine->id)->update(['plastic_level' => 80.25]);
        }, function () use ($machine) {
            $this->putJson('/api/admin/bin-simulation', ['aluminum' => 0.25, 'plastic' => 0.5, 'paper' => 0.75])->assertOk();
            $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 74.99])->assertOk();
            $settings = json_decode(DB::table('operational_audit_logs')->where('action', 'bin_simulation_updated')->lockForUpdate()->sole()->details, true);
            $bins = json_decode(DB::table('operational_audit_logs')->where('action', 'update_bin_levels')->lockForUpdate()->sole()->details, true);
            $this->assertSame(1.25, $settings['before']['plastic']);
            $this->assertSame(80.25, $bins['before']['plastic_level']);
            $this->assertSame(74.99, $bins['after']['plastic_level']);
        });
    }
}
