<?php

namespace Tests\Feature\Admin;

use App\Models\{AdminLog, Location, RvmMachine, User};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\DemoRole\DemoMachineTestCase;

class LocationAdminTest extends DemoMachineTestCase
{
    protected function beforeRefreshingDatabase(): void
    {
        parent::beforeRefreshingDatabase();
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
    }

    public function test_station_crud_matrix(): void
    {
        $admin = $this->member('admin');
        foreach ([false, true] as $enabled) {
            config(['platform.enabled' => $enabled]);
            Sanctum::actingAs($admin);
            $station = $this->postJson('/api/admin/locations', ['name' => 'Campus', 'spot' => 'Entrance',
                'latitude' => -90, 'longitude' => 180])->assertCreated()->json('location');
            $id = $station['id'];
            $this->assertSame(0, $station['machines_count']);
            $this->putJson('/api/admin/locations/'.$id, ['name' => 'Renamed', 'spot' => null,
                'latitude' => null, 'longitude' => null])->assertOk()->assertJsonPath('location.spot', null);
            $m = $this->postJson('/api/admin/machines', ['machine_code' => 'STATION-'.(int) $enabled,
                'name' => 'Device', 'location_id' => $id, 'location_name' => 'Floor 2', 'is_demo' => true,
                'latitude' => 3, 'longitude' => 101])->assertCreated()->json('machine');
            $this->assertSame($id, (int) RvmMachine::findOrFail($m['id'])->location_id);
            $this->assertSame('Floor 2', $m['location_name']);
            $this->assertEquals(3, $m['latitude']);
            DB::table('rvm_machines')->where('id', $m['id'])->update(['api_key_hash' => 'private-test-hash-'.$m['id']]);
            foreach (['', '?types=all'] as $suffix) {
                $projected = collect($this->getJson('/api/admin/machines'.$suffix)->assertOk()->json('machines'))->firstWhere('id', $m['id']);
                $this->assertSame($id, $projected['location_id']);
                $this->assertSame('Renamed', $projected['station']['name']);
                $this->assertSame('Floor 2', $projected['location_name']);
                $this->assertArrayNotHasKey('api_key_hash', $projected);
            }
            $this->getJson('/api/admin/locations')->assertOk()->assertJsonFragment(['id' => $id, 'machines_count' => 1]);
            $this->deleteJson('/api/admin/locations/'.$id)->assertStatus(409);
            $history = $this->makeSession($this->member(), RvmMachine::findOrFail($m['id']));
            $real = $this->machine(false, ['location_id' => $id, 'location_name' => 'Ground floor']);
            $target = $this->postJson('/api/admin/locations', ['name' => 'Target'])->assertCreated()->json('location.id');
            $this->postJson('/api/admin/locations/'.$id.'/merge', ['target_id' => $target])->assertOk()
                ->assertJsonPath('location.id', $target)->assertJsonPath('location.machines_count', 2);
            $this->assertNull(Location::find($id));
            $this->assertSame($target, (int) RvmMachine::findOrFail($m['id'])->location_id);
            $this->assertTrue(RvmMachine::findOrFail($m['id'])->is_demo);
            $this->assertFalse($real->fresh()->is_demo);
            $this->assertSame($target, (int) $real->fresh()->location_id);
            $this->assertSame('Ground floor', $real->fresh()->location_name);
            $this->assertSame('Floor 2', RvmMachine::findOrFail($m['id'])->location_name);
            $this->assertEquals(3, RvmMachine::findOrFail($m['id'])->latitude);
            $this->assertSame($m['id'], $history->fresh()->machine_id);
            $this->putJson('/api/admin/machines/'.$m['id'], ['location_id' => null])->assertOk();
            $this->putJson('/api/admin/machines/'.$real->id, ['location_id' => null])->assertOk();
            $this->getJson('/api/admin/machines')->assertOk()->assertJsonFragment(['id' => $m['id'], 'location_id' => null, 'station' => null]);
            $this->deleteJson('/api/admin/locations/'.$target)->assertOk();
        }
        $actions = DB::table('operational_audit_logs')->pluck('action')->all();
        foreach (['create_location', 'update_location', 'merge_location', 'delete_location', 'create_machine', 'update_machine'] as $action) {
            $this->assertContains($action, $actions);
        }
        $this->assertSame(AdminLog::count(), count($actions));
        $audit = json_decode(DB::table('operational_audit_logs')->where('action', 'update_location')->first()->details, true);
        $this->assertSame('Campus', $audit['before']['name']);
        $this->assertSame('Renamed', $audit['after']['name']);
        $this->assertSame($admin->id, $audit['original_actor_id']);
        Sanctum::actingAs($this->member());
        foreach (['get', 'post', 'put', 'delete'] as $method) {
            $uri = '/api/admin/locations'.(in_array($method, ['put', 'delete']) ? '/999' : '');
            $this->{$method.'Json'}($uri, [])->assertForbidden();
        }
        $this->postJson('/api/admin/locations/999/merge', ['target_id' => 1])->assertForbidden();
    }

    public function test_station_validation_and_atomic_failures(): void
    {
        Sanctum::actingAs($this->member('admin'));
        foreach ([['latitude' => 1], ['longitude' => 1], ['latitude' => 91, 'longitude' => 0],
            ['latitude' => 0, 'longitude' => -181], ['spot' => str_repeat('x', 161)], ['name' => str_repeat('x', 256)]] as $invalid) {
            $this->postJson('/api/admin/locations', $invalid + ['name' => 'Invalid'])->assertUnprocessable();
        }
        $a = Location::create(['name' => 'A', 'latitude' => 1, 'longitude' => 2]);
        $b = Location::create(['name' => 'B']);
        $m = $this->machine(false, ['location_id' => $a->id]);
        $this->putJson('/api/admin/locations/'.$a->id, ['latitude' => null])->assertUnprocessable();
        $this->postJson('/api/admin/locations/'.$a->id.'/merge', ['target_id' => $a->id])->assertUnprocessable();
        $this->postJson('/api/admin/locations/'.$a->id.'/merge', ['target_id' => 999999])->assertUnprocessable();
        $this->withoutExceptionHandling();
        AdminLog::creating(fn () => throw new \RuntimeException('audit unavailable'));
        try {
            foreach ([fn () => $this->postJson('/api/admin/locations', ['name' => 'Rolled back']),
                fn () => $this->putJson('/api/admin/locations/'.$a->id, ['name' => 'Changed']),
                fn () => $this->postJson('/api/admin/locations/'.$a->id.'/merge', ['target_id' => $b->id]),
                fn () => $this->deleteJson('/api/admin/locations/'.$b->id),
                fn () => $this->postJson('/api/admin/machines', ['name' => 'New', 'machine_code' => 'ROLLBACK', 'location_id' => $b->id])]
                as $operation) {
                try { $operation(); $this->fail('Audit failure must escape.'); }
                catch (\RuntimeException $e) { $this->assertSame('audit unavailable', $e->getMessage()); }
                $this->assertSame('A', $a->fresh()->name);
                $this->assertNotNull($b->fresh());
                $this->assertSame($a->id, (int) $m->fresh()->location_id);
                $this->assertDatabaseMissing('locations', ['name' => 'Rolled back']);
                $this->assertDatabaseMissing('rvm_machines', ['machine_code' => 'ROLLBACK']);
                $this->assertDatabaseCount('admin_logs', 0);
                $this->assertDatabaseCount('operational_audit_logs', 0);
            }
        } finally { AdminLog::flushEventListeners(); }
    }

    public function test_old_admin_station_payloads_rejected(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $station = Location::create(['name' => 'Identity']);
        $m = $this->machine(false, ['location_id' => $station->id]);
        $count = Location::count();
        foreach ([false, true] as $mode) foreach (['en', 'my', 'id'] as $locale) {
            config(['platform.enabled' => $mode]);
            $this->withHeader('X-App-Locale', $locale);
            $payload = ['name' => 'Old draft', 'location_name' => 'Old station', 'latitude' => 3, 'longitude' => 101];
            foreach ([['post', '/api/admin/machines', $payload + ['machine_code' => 'OLD']],
                ['put', '/api/admin/machines/'.$m->id, $payload],
                ['post', '/api/admin/machines', ['name' => 'No selection', 'machine_code' => 'MISSING']],
                ['put', '/api/admin/machines/'.$m->id, ['latitude' => null]]] as [$method, $uri, $data]) {
                $response = $this->{$method.'Json'}($uri, $data)->assertUnprocessable()
                    ->assertJsonPath('code', 'station_selection_required')->assertJsonValidationErrors('location_id');
                $this->assertTrue(app('translator')->has('messages.admin_station_form_outdated', $locale, false));
                $response->assertJsonPath('message', __('messages.admin_station_form_outdated'));
            }
            $this->assertSame($count, Location::count());
            $this->assertSame($station->id, (int) $m->fresh()->location_id);
            $this->assertDatabaseCount('admin_logs', 0);
            $this->assertDatabaseCount('operational_audit_logs', 0);
        }
        $this->putJson('/api/admin/machines/'.$m->id, ['name' => 'Unrelated'])->assertOk();
        $this->assertSame($station->id, (int) $m->fresh()->location_id);
        $this->putJson('/api/admin/machines/'.$m->id, ['location_id' => null])->assertOk();
        $this->assertNull($m->fresh()->location_id);
    }

    public function test_station_edit_contention(): void
    {
        $admin = $this->member('admin'); Sanctum::actingAs($admin);
        $source = Location::create(['name' => 'Source']); $target = Location::create(['name' => 'Target']);
        $m = $this->machine(false, ['location_id' => $source->id]);
        config(['database.connections.station_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('station_peer'); $peer->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $queries = []; DB::listen(function ($q) use (&$queries) { if ($q->connectionName === 'mysql') $queries[] = strtolower($q->sql); });
        $observed = [];
        AdminLog::creating(function ($log) use ($peer, $m, &$observed) {
            if (!in_array($log->action, ['merge_location', 'update_machine'])) return;
            try {
                $peer->transaction(fn () => $peer->table('rvm_machines')->where('id', $m->id)->lockForUpdate()->first());
                $this->fail('Machine lock released before audit.');
            } catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
            $observed[] = $log->action;
        });
        try {
            foreach ([fn () => $this->postJson('/api/admin/locations/'.$source->id.'/merge', ['target_id' => $target->id]),
                fn () => $this->putJson('/api/admin/machines/'.$m->id, ['location_id' => null])] as $operation) {
                $queries = []; $operation()->assertOk();
                $locks = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'for update')));
                $userLocks = array_values(array_filter($locks, fn ($sql) => str_contains($sql, '`users`')));
                $this->assertCount(1, $userLocks);
                $this->assertStringContainsString('order by `id` asc', $userLocks[0]);
                $machineLock = collect($locks)->first(fn ($sql) => str_contains($sql, '`rvm_machines`'));
                $this->assertNotNull($machineLock);
                $this->assertLessThan(array_search($machineLock, $locks), array_search($userLocks[0], $locks));
            }
            $this->assertSame(['merge_location', 'update_machine'], $observed);
        } finally { AdminLog::flushEventListeners(); DB::purge('station_peer'); }
    }

    public function test_station_merge_uses_current_membership_and_snapshots(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $source = Location::create(['name' => 'Old source']);
        $target = Location::create(['name' => 'Target']);
        $m = $this->machine(false, ['location_id' => $target->id]);
        $this->stale(function () use ($source, $m) {
            DB::table('locations')->where('id', $source->id)->update(['name' => 'Current source']);
            DB::table('rvm_machines')->where('id', $m->id)->update(['location_id' => $source->id]);
        }, function () use ($source, $target, $m) {
            $this->postJson('/api/admin/locations/'.$source->id.'/merge', ['target_id' => $target->id])
                ->assertOk()->assertJsonPath('location.machines_count', 1);
            $audit = json_decode(DB::table('operational_audit_logs')->where('action', 'merge_location')->sole()->details, true);
            $this->assertSame('Current source', $audit['before']['source']['name']);
            $this->assertSame(1, $audit['before']['source']['machines_count']);
            $this->assertSame(0, $audit['before']['target']['machines_count']);
            $this->assertSame($m->id, $audit['before']['machines'][0]['id']);
            $this->assertSame($source->id, $audit['before']['machines'][0]['location_id']);
            $this->assertSame($target->id, $audit['after']['machines'][0]['location_id']);
        });
    }

    public function test_station_audit_messages_follow_admin_locale(): void
    {
        Sanctum::actingAs($this->member('admin'));
        foreach (['en' => ['Created station: Source', 'Updated station: Renamed', 'Merged station: Renamed into Target', 'Deleted station: Target'],
            'my' => ['Stesen dicipta: Source', 'Stesen dikemas kini: Renamed', 'Stesen digabungkan: Renamed ke Target', 'Stesen dipadam: Target'],
            'id' => ['Stasiun dibuat: Source', 'Stasiun diperbarui: Renamed', 'Stasiun digabungkan: Renamed ke Target', 'Stasiun dihapus: Target']]
            as $locale => $messages) {
            $this->withHeader('X-App-Locale', $locale);
            $id = $this->postJson('/api/admin/locations', ['name' => 'Source'])->assertCreated()->json('location.id');
            $this->assertSame($messages[0], json_decode(AdminLog::latest('id')->firstOrFail()->details, true)['message']);
            $this->putJson('/api/admin/locations/'.$id, ['name' => 'Renamed'])->assertOk();
            $this->assertSame($messages[1], json_decode(AdminLog::latest('id')->firstOrFail()->details, true)['message']);
            $target = Location::create(['name' => 'Target']);
            $this->postJson('/api/admin/locations/'.$id.'/merge', ['target_id' => $target->id])->assertOk();
            $this->assertSame($messages[2], json_decode(AdminLog::latest('id')->firstOrFail()->details, true)['message']);
            $this->deleteJson('/api/admin/locations/'.$target->id)->assertOk();
            $this->assertSame($messages[3], json_decode(AdminLog::latest('id')->firstOrFail()->details, true)['message']);
        }
    }
}
