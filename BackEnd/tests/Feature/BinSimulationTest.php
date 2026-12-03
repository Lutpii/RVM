<?php

namespace Tests\Feature;

use App\Models\{AppSetting, PointsHistory, RecyclingSession, RvmMachine, SessionItem, Transaction, User};
use App\Services\{BinLevels, PlatformTelemetry, SettingsStore};
use App\Support\BinSimulation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BinSimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
    }

    private function admin(): User
    {
        $user = User::create(['name' => 'Bin admin', 'email' => uniqid('bin-').'@test.local', 'role' => 'admin', 'is_verified' => true]);
        Sanctum::actingAs($user, ['*']);
        return $user;
    }

    private function machine(array $attributes = []): RvmMachine
    {
        return RvmMachine::create($attributes + ['machine_code' => uniqid('SIM-'), 'name' => 'Simulated RVM',
            'machine_type' => 'rvm', 'status' => 'active', 'plastic_level' => 79]);
    }

    public function test_fractional_settings_schema(): void
    {
        $this->getJson('/api/admin/bin-simulation')->assertUnauthorized();
        $admin = $this->admin();
        $defaults = ['aluminum' => 0.25, 'plastic' => 0.5, 'paper' => 0.75];
        $this->assertEquals($defaults, $this->getJson('/api/admin/bin-simulation')->assertOk()->json('settings'));
        $this->assertEquals($defaults, AppSetting::findOrFail('bin_simulation')->value);
        foreach ([0, -1, 100.01, 0.001, null, 'abc'] as $invalid) {
            $this->putJson('/api/admin/bin-simulation', ['aluminum' => 0.25, 'plastic' => 0.5, 'paper' => $invalid])
                ->assertUnprocessable();
        }
        $this->putJson('/api/admin/bin-simulation', ['aluminum' => 0.25, 'plastic' => 0.5])->assertUnprocessable();
        $this->assertSame(0, DB::table('operational_audit_logs')->where('action', 'bin_simulation_updated')->count());
        $next = ['aluminum' => 0.01, 'plastic' => 1.25, 'paper' => 100];
        $this->putJson('/api/admin/bin-simulation', $next)->assertOk()->assertJsonPath('settings.plastic', 1.25);
        $this->assertSame(1.25, app(BinSimulation::class)->incrementFor('plastic'));
        $audit = json_decode(DB::table('operational_audit_logs')->where('action', 'bin_simulation_updated')->sole()->details, true);
        $this->assertEquals($defaults, $audit['before']);
        $this->assertEquals($next, $audit['after']);
        $this->assertSame($admin->id, $audit['original_actor_id']);
        $this->assertSame('binSimulation', $audit['message_key'] ?? null);
        foreach (['aluminum_level', 'plastic_level', 'glass_level', 'paper_level'] as $column) {
            $metadata = DB::selectOne('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', ['rvm_machines', $column]);
            $this->assertSame('decimal(5,2)', $metadata->COLUMN_TYPE);
            $this->assertSame('NO', $metadata->IS_NULLABLE);
            $this->assertEquals(0, $metadata->COLUMN_DEFAULT);
        }
        foreach ([0, 1, 79, 90, 100] as $level) {
            $machine = $this->machine(['plastic_level' => $level]);
            $this->assertEquals($level, $machine->fresh()->plastic_level);
            $machine->update(['plastic_level' => 0.25]);
            $this->assertSame(0.25, $machine->fresh()->plastic_level);
        }
        Sanctum::actingAs(User::create(['name' => 'Member', 'email' => uniqid('member-').'@test.local', 'is_verified' => true]), ['*']);
        $this->getJson('/api/admin/bin-simulation')->assertForbidden();
        $this->putJson('/api/admin/bin-simulation', $next)->assertForbidden();
    }

    public function test_all_capacity_writers(): void
    {
        $admin = $this->admin();
        $machine = $this->machine();
        $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 79.25])
            ->assertOk()->assertJsonPath('machine.plastic_level', 79.25);
        $levels = app(BinLevels::class);
        $levels->addAccepted($machine, 'plastic', 0.5, 'item:one');
        $levels->addAccepted($machine, 'plastic', 1.25, 'item:one'); // replay retains original increment snapshot
        $this->assertSame(79.75, $machine->fresh()->plastic_level);
        $proof = AppSetting::findOrFail('bin:'.hash('sha224', 'item:one'))->value;
        $this->assertSame(0.5, $proof['increment']);
        $this->assertSame(79.75, $proof['after']);
        $this->assertSame(hash('sha256', '{"machine_id":'.$machine->id.',"material":"plastic"}'), $proof['canonical_hash']);
        try {
            $levels->addAccepted($machine, 'paper', 0.75, 'item:one');
            $this->fail('Changed canonical material must conflict');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertEquals(0, $machine->fresh()->paper_level);
        $this->assertSame(79.75, app(PlatformTelemetry::class)->fillLevel($machine->fresh(), now()));
        $session = RecyclingSession::create(['session_code' => uniqid('BIN-'), 'machine_id' => $machine->id,
            'user_id' => $admin->id, 'status' => 'active']);
        $item = $session->items()->create(['machine_id' => $machine->id, 'user_id' => $admin->id,
            'status' => SessionItem::NEEDS_CHECK, 'material' => 'plastic']);
        $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 0, 'paper_level' => 25])
            ->assertConflict();
        $this->assertSame(79.75, $machine->fresh()->plastic_level);
        $this->assertEquals(0, $machine->fresh()->paper_level);
        $item->update(['status' => SessionItem::CREDITED]);
        $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 0])->assertOk();
        $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 0])->assertOk();
        $this->assertSame(2, DB::table('operational_audit_logs')->where('action', 'update_bin_levels')->count());
        $dsme = $this->machine(['machine_code' => 'RVM-DSME']);
        Http::preventStrayRequests();
        $this->putJson('/api/admin/machines/'.$dsme->id.'/bin-levels', ['plastic_level' => 0])->assertConflict();
        foreach ([null, -0.01, 100.01, 1.001] as $invalid) {
            $this->putJson('/api/admin/machines/'.$machine->id.'/bin-levels', ['paper_level' => $invalid])->assertUnprocessable();
        }
    }

    public function test_settings_and_bin_edit_audit_failures_roll_back(): void
    {
        $this->admin();
        $machine = $this->machine();
        $this->getJson('/api/admin/bin-simulation')->assertOk();
        $this->withoutExceptionHandling();
        $fail = function () { throw new \RuntimeException('audit unavailable'); };
        \App\Models\AdminLog::creating($fail);
        try {
            foreach ([['/api/admin/bin-simulation', ['aluminum' => 1, 'plastic' => 2, 'paper' => 3]],
                ['/api/admin/machines/'.$machine->id.'/bin-levels', ['plastic_level' => 40]]] as [$url, $payload]) {
                try { $this->putJson($url, $payload); $this->fail('Expected atomic audit failure'); }
                catch (\RuntimeException $e) { $this->assertSame('audit unavailable', $e->getMessage()); }
            }
            $this->assertSame(79.0, $machine->fresh()->plastic_level);
            $this->assertSame(0.5, app(BinSimulation::class)->incrementFor('plastic'));
            $this->assertSame(0, DB::table('operational_audit_logs')->whereIn('action', ['update_bin_levels', 'bin_simulation_updated'])->count());
        } finally { \App\Models\AdminLog::flushEventListeners(); }
    }

    public function test_weight_projections(): void
    {
        $admin = $this->admin();
        $machine = $this->machine();
        $session = RecyclingSession::create(['session_code' => uniqid('WEIGHT-'), 'machine_id' => $machine->id,
            'user_id' => $admin->id, 'status' => 'completed']);
        $tx = Transaction::create(['session_id' => $session->id, 'machine_id' => $machine->id, 'user_id' => $admin->id,
            'material_selected' => 'plastic', 'is_valid' => true, 'weight_grams' => 23, 'points_earned' => 5]);
        foreach (['/api/admin/users/'.$admin->id, '/api/admin/transactions', '/api/sessions/'.$session->session_code,
            '/api/sessions/'.$session->session_code.'/summary'] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertWeightFree($response->json());
        }
        $this->assertSame(23, (int) $tx->fresh()->weight_grams);
    }

    private function assertWeightFree(array $payload): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['weight', 'weight_grams']);
            if (is_array($value)) $this->assertWeightFree($value);
        }
    }
}
