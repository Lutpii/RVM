<?php

namespace Tests\Feature\DemoRole;

use App\Models\{AppSetting, QrSession, RecyclingSession, RvmMachine, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class DemoMachineTestCase extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        RvmMachine::query()->delete();
        AppSetting::updateOrCreate(['key' => 'demo_role'], ['value' => ['enabled' => true]]);
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
    }

    protected function member(string $role = 'user'): User
    {
        $u = new User(['name' => 'Visitor', 'email' => Str::uuid().'@test.local',
            'role' => $role === 'admin' ? 'admin' : 'user', 'is_verified' => true, 'total_points' => 20]);
        $u->forceFill(['account_role' => $role, 'demo_total_points' => 7])->save();
        return $u;
    }

    protected function machine(bool $demo = false, array $extra = []): RvmMachine
    {
        return RvmMachine::create($extra + ['machine_code' => Str::random(12), 'name' => 'Secret booth',
            'location_name' => 'Lobby', 'status' => 'active', 'is_demo' => $demo]);
    }

    protected function qr(User $u, RvmMachine $m, string $status = 'scanned'): QrSession
    {
        return QrSession::create(['machine_id' => $m->id, 'qr_token' => Str::upper(Str::random(6)),
            'kiosk_token' => $status === 'scanned' ? Str::random(64) : null,
            'scanned_by' => $status === 'scanned' ? $u->id : null,
            'status' => $status, 'expires_at' => now()->addHour()]);
    }

    protected function makeSession(User $u, RvmMachine $m): RecyclingSession
    {
        return RecyclingSession::create(['session_code' => 'TEST-'.Str::random(12), 'user_id' => $u->id,
            'machine_id' => $m->id, 'status' => 'active', 'start_points' => 20, 'started_at' => now()]);
    }

    protected function start(User $u, RvmMachine $m, ?QrSession $qr = null)
    {
        Sanctum::actingAs($u);
        $qr ??= $this->qr($u, $m);
        return $this->postJson('/api/sessions/start', ['machine_id' => $m->id, 'qr_token' => $qr->qr_token]);
    }

    protected function editClass(User $admin, RvmMachine $m, bool $demo)
    {
        Sanctum::actingAs($admin);
        return $this->putJson('/api/admin/machines/'.$m->id, ['is_demo' => $demo]);
    }

    protected function stale(callable $peerAction, callable $action): mixed
    {
        config(['database.connections.audience_peer' => config('database.connections.mysql')]);
        DB::beginTransaction();
        try {
            DB::table('rvm_machines')->count();
            DB::setDefaultConnection('audience_peer');
            try { $peerAction(); } finally { DB::setDefaultConnection('mysql'); }
            return $action();
        } finally { DB::rollBack(); DB::purge('audience_peer'); }
    }
}
