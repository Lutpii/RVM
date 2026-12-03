<?php

namespace Tests\Feature\DemoRole;

use App\Models\{AppSetting, CompactorBatch, ComposterDeposit, Location, RecyclingSession, SessionItem};
use App\Services\{ItemCreditService, PlatformCreditService};
use Illuminate\Support\Facades\{DB, Http};
use Laravel\Sanctum\Sanctum;

class MachineAudienceTest extends DemoMachineTestCase
{
    public function test_discovery_matrix(): void
    {
        config(['platform.enabled' => true]);
        $hidden = Location::create(['name' => 'Demo only']);
        $shared = Location::create(['name' => 'Shared', 'spot' => 'Shared spot', 'latitude' => 3.54, 'longitude' => 103.43]);
        $demo = $this->machine(true, ['location_id' => $hidden->id]);
        $real = $this->machine(false, ['location_id' => $shared->id]);
        $mixed = $this->machine(true, ['location_id' => $shared->id]);
        $realNull = $this->machine(false);
        $demoNull = $this->machine(true);
        $this->machine(false, ['status' => 'inactive', 'location_id' => $shared->id]);
        foreach ([true, false] as $enabled) {
            AppSetting::whereKey('demo_role')->update(['value' => ['enabled' => $enabled]]);
            foreach ([null, 'user', 'demo', 'admin'] as $role) {
                $this->app['auth']->forgetGuards();
                if ($role) Sanctum::actingAs($this->member($role));
                $ids = match ($role) {
                    'demo' => [$demo->id, $mixed->id, $demoNull->id],
                    'admin' => [$demo->id, $real->id, $mixed->id, $realNull->id, $demoNull->id],
                    default => [$real->id, $realNull->id],
                };
                $v1 = $this->getJson('/api/platform/locations?scope=all&is_demo=1')->assertOk()->json('stations');
                $v1Ids = collect($v1)->flatMap(fn ($s) => collect($s['places'])->flatMap(fn ($p) => $p['machines']))->pluck('id')->all();
                $this->assertSame(array_values(array_diff($ids, [$realNull->id, $demoNull->id])), $v1Ids);
                $response = $this->getJson('/api/platform/locations?schema=stations_v2&scope=all&is_demo=1')->assertOk()
                    ->assertJsonPath('schema_version', 2);
                $stations = $response->json('stations');
                $this->assertSame($ids, collect($stations)->flatMap(fn ($s) => $s['machines'])->pluck('id')->all());
                $stationIds = match ($role) {
                    'demo' => ['location:'.$hidden->id, 'location:'.$shared->id, 'unassigned:'.$demoNull->id],
                    'admin' => ['location:'.$hidden->id, 'location:'.$shared->id, 'unassigned:'.$realNull->id, 'unassigned:'.$demoNull->id],
                    default => ['location:'.$shared->id, 'unassigned:'.$realNull->id],
                };
                $this->assertSame($stationIds, array_column($stations, 'id'));
                $this->assertStringNotContainsString('api_key', $response->getContent());
                $this->getJson('/api/machines?scope=all&is_demo=1')->assertOk()->assertJsonCount(count($ids), 'machines');
            }
        }
        $this->withHeader('Authorization', 'Bearer invalid')->getJson('/api/platform/locations?schema=stations_v2')->assertUnauthorized();
    }

    public function test_machine_list_adds_nullable_station_without_changing_legacy_fields(): void
    {
        $station = Location::create(['name' => 'Canonical name', 'spot' => 'Station spot', 'latitude' => 3.54, 'longitude' => 103.43]);
        $assigned = $this->machine(false, ['location_id' => $station->id, 'latitude' => 1.25, 'longitude' => 101.25]);
        $assigned->forceFill(['api_key_hash' => 'private-machine-secret', 'display_order' => 1])->save();
        $unassigned = $this->machine();
        $this->machine(true, ['location_id' => $station->id]);
        $this->machine(false, ['location_id' => $station->id, 'machine_type' => 'compactor']);
        foreach ([false, true] as $platform) {
            config(['platform.enabled' => $platform]);
            $response = $this->getJson('/api/machines')->assertOk()->assertJsonCount(2, 'machines')
                ->assertJsonPath('machines.0.id', $assigned->id)->assertJsonPath('machines.0.location_id', $station->id)
                ->assertJsonPath('machines.0.name', 'Secret booth')->assertJsonPath('machines.0.location_name', 'Lobby')
                ->assertJsonPath('machines.0.latitude', '1.2500000')->assertJsonPath('machines.0.longitude', '101.2500000')
                ->assertJsonPath('machines.1.id', $unassigned->id)->assertJsonPath('machines.1.location_id', null)
                ->assertJsonPath('machines.1.station', null);
            $this->assertSame(['id' => $station->id, 'name' => 'Canonical name', 'spot' => 'Station spot',
                'latitude' => 3.54, 'longitude' => 103.43], $response->json('machines.0.station'));
            $this->assertEqualsCanonicalizing(['id', 'machine_code', 'name', 'location_name', 'latitude', 'longitude', 'status',
                'aluminum_level', 'plastic_level', 'glass_level', 'paper_level', 'last_seen_at', 'fault_active', 'is_demo',
                'location_id', 'station'], array_keys($response->json('machines.0')));
            $this->assertStringNotContainsString('private-machine-secret', $response->getContent());
            $response->assertJsonMissingPath('machines.0.location')->assertJsonMissingPath('machines.0.api_key_hash');
        }
    }

    public function test_ownerless_platform_activity_still_locks_machine_class_after_purge(): void
    {
        $admin = $this->member('admin');
        foreach ([CompactorBatch::class => 'compactor', ComposterDeposit::class => 'composter'] as $model => $type) {
            $machine = $this->machine(true, ['machine_type' => $type]);
            $activity = $model::create(['machine_id' => $machine->id, 'points_earned' => 10, 'carbon_kg' => 1]
                + ($type === 'compactor' ? ['plastic_count' => 2, 'aluminum_count' => 0] : ['weight_kg' => 1]));

            $this->assertNull($activity->fresh()->user_id);
            $this->assertSame(1, (int) $machine->fresh()->activity_count);
            $activity->delete();
            $this->editClass($admin, $machine, false)->assertStatus(422)->assertJsonPath('code', 'machine_class_locked');
        }
    }

    public function test_failed_history_insert_rolls_back_its_machine_counter(): void
    {
        $owner = $this->member();
        $machine = $this->machine();
        $session = $this->makeSession($owner, $machine);
        $duplicate = $session->replicate();
        $duplicate->id = $session->id;

        try {
            $duplicate->save();
            $this->fail('A duplicate history row must be refused.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame(1062, (int) $e->errorInfo[1]);
        }

        $this->assertSame(1, (int) $machine->fresh()->activity_count);
        $this->assertSame(1, $machine->sessions()->count());
    }

    public function test_history_creation_takes_an_exclusive_owner_lock(): void
    {
        $u = $this->member(); $rvm = $this->machine();
        $cmp = $this->machine(true, ['machine_type' => 'compactor']);
        $cps = $this->machine(true, ['machine_type' => 'composter']);
        config(['database.connections.audience_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('audience_peer');
        $timeout = DB::selectOne('SELECT @@innodb_lock_wait_timeout AS n')->n;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $peer->beginTransaction();
        $peer->table('users')->where('id', $u->id)->sharedLock()->first();
        $outcomes = [];
        try {
            foreach ([fn () => $this->makeSession($u, $rvm),
                fn () => app(PlatformCreditService::class)->creditCompactorBatch($u, $cmp, 1, 0, 0),
                fn () => app(PlatformCreditService::class)->creditComposterDeposit($u, $cps, 1)] as $create) {
                try { $create(); $outcomes[] = null; }
                catch (\Illuminate\Database\QueryException|\Illuminate\Database\DeadlockException $e) {
                    // Laravel wraps nested lock timeouts as DeadlockException.
                    while ($e instanceof \Illuminate\Database\DeadlockException && $e->getPrevious()) $e = $e->getPrevious();
                    $this->assertInstanceOf(\Illuminate\Database\QueryException::class, $e);
                    $outcomes[] = (int) $e->errorInfo[1];
                }
            }
        } finally {
            $peer->rollBack(); DB::purge('audience_peer');
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $timeout);
        }
        $this->assertSame([1205, 1205, 1205], $outcomes);
        $this->assertSame(0, (int) $rvm->fresh()->activity_count);
        $this->assertSame(0, (int) $cmp->fresh()->activity_count);
        $this->assertSame(0, (int) $cps->fresh()->activity_count);
    }

    public function test_machine_edit_locks_user_before_machine_through_audit(): void
    {
        $admin = $this->member('admin'); $m = $this->machine();
        $creditMachine = $this->machine(); $session = $this->makeSession($admin, $creditMachine);
        $item = $session->items()->create(['machine_id' => $creditMachine->id, 'user_id' => $admin->id,
            'status' => SessionItem::DROPPED, 'material' => 'plastic', 'confidence' => .95,
            'quoted_points' => 5, 'is_mock' => false, 'deposit_job_id' => 'contended-credit', 'dropped_at' => now()]);
        config(['database.connections.audience_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('audience_peer');
        $peer->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $timeout = DB::selectOne('SELECT @@innodb_lock_wait_timeout AS n')->n;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $queries = [];
        DB::listen(function ($q) use (&$queries) { if ($q->connectionName === 'mysql') $queries[] = strtolower($q->sql); });
        $peer->beginTransaction();
        $peer->table('users')->where('id', $admin->id)->lockForUpdate()->first();
        $this->withoutExceptionHandling();
        try {
            try { $this->editClass($admin, $m, true); $this->fail('Actor lock must block machine edit.'); }
            catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
            $this->assertFalse($m->fresh()->is_demo);
            $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, '`rvm_machines`') && str_contains($sql, 'for update'))));
        } finally { $peer->rollBack(); DB::statement('SET SESSION innodb_lock_wait_timeout = '.(int) $timeout); }
        $observed = false;
        \App\Models\AdminLog::creating(function ($log) use ($peer, $m, $admin, $session, $item, $creditMachine, &$observed) {
            if ($log->action !== 'update_machine') return;
            try {
                $peer->transaction(fn () => $peer->table('rvm_machines')->where('id', $m->id)->lockForUpdate()->first());
                $this->fail('Machine lock must remain held through audit.');
            } catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
            try {
                $peer->transaction(fn () => $peer->table('users')->where('id', $admin->id)->update(['name' => 'Contended edit']));
                $this->fail('User edits must serialize before machine mutation/audit.');
            } catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
            DB::setDefaultConnection('audience_peer');
            try {
                try {
                    app(ItemCreditService::class)->credit($session, $item->id, $creditMachine);
                    $this->fail('Credit must wait at the operations barrier before user/machine locks.');
                } catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1205, (int) $e->errorInfo[1]); }
            } finally { DB::setDefaultConnection('mysql'); }
            $observed = true;
        });
        try {
            $queries = [];
            $this->editClass($admin, $m, true)->assertOk();
            $this->assertTrue($observed);
            $locks = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'for update')));
            $userLocks = array_values(array_filter($locks, fn ($sql) => str_contains($sql, '`users`')));
            $this->assertCount(1, $userLocks);
            $this->assertStringContainsString('order by `id` asc', $userLocks[0]);
            $machineLock = collect($locks)->first(fn ($sql) => str_contains($sql, '`rvm_machines`'));
            $this->assertNotNull($machineLock);
            $this->assertLessThan(array_search($machineLock, $locks), array_search($userLocks[0], $locks));
            $this->assertSame('Visitor', $admin->fresh()->name);
            $this->assertSame(20, (int) $admin->fresh()->total_points);
            $this->assertDatabaseCount('transactions', 0);
            $this->assertDatabaseCount('points_history', 0);
        } finally {
            \App\Models\AdminLog::flushEventListeners();
            DB::purge('audience_peer');
        }
    }

    public function test_machine_edit_audit_failure_rolls_back_station_and_class(): void
    {
        $admin = $this->member('admin'); $old = Location::create(['name' => 'Old']); $new = Location::create(['name' => 'New']);
        $m = $this->machine(false, ['location_id' => $old->id]);
        $this->withoutExceptionHandling();
        \App\Models\AdminLog::creating(fn () => throw new \RuntimeException('audit unavailable'));
        Sanctum::actingAs($admin);
        try {
            try {
                $this->putJson('/api/admin/machines/'.$m->id, ['location_id' => $new->id, 'is_demo' => true]);
                $this->fail('Audit failure must escape.');
            } catch (\RuntimeException $e) { $this->assertSame('audit unavailable', $e->getMessage()); }
            $this->assertSame($old->id, (int) $m->fresh()->location_id);
            $this->assertFalse($m->fresh()->is_demo);
            $this->assertDatabaseCount('admin_logs', 0);
            $this->assertDatabaseCount('operational_audit_logs', 0);
        } finally { \App\Models\AdminLog::flushEventListeners(); }
    }

    // Catch unscoped public queries and attempts to broaden them with input.
    public function test_anonymous_and_user_see_real_machines_only(): void
    {
        $real = $this->machine(); $this->machine(true);
        foreach ([null, $this->member()] as $viewer) {
            if ($viewer) Sanctum::actingAs($viewer);
            $this->getJson('/api/machines?scope=all&is_demo=1')->assertOk()
                ->assertJsonCount(1, 'machines')->assertJsonPath('machines.0.id', $real->id);
        }
        $this->withHeader('Authorization', 'Bearer invalid')->getJson('/api/machines')->assertUnauthorized();
    }

    public function test_demo_sees_demo_only_admin_sees_all(): void
    {
        $this->machine(); $demo = $this->machine(true);
        Sanctum::actingAs($this->member('demo'));
        $this->getJson('/api/machines')->assertOk()->assertJsonCount(1, 'machines')->assertJsonPath('machines.0.id', $demo->id);
        Sanctum::actingAs($this->member('admin'));
        $this->getJson('/api/machines')->assertOk()->assertJsonCount(2, 'machines');
    }

    public function test_user_cannot_fetch_demo_machine_detail(): void
    {
        $demo = $this->machine(true); Sanctum::actingAs($this->member());
        $hidden = $this->getJson('/api/machines/'.$demo->id)->assertNotFound()->json();
        $this->assertSame($hidden, $this->getJson('/api/machines/999999')->assertNotFound()->json());
        $this->getJson('/api/machines/'.$demo->machine_code)->assertNotFound();
    }

    public function test_kiosk_lookup_returns_minimal_fields(): void
    {
        $m = $this->machine(true);
        $this->getJson('/api/kiosk/machines/'.$m->machine_code)->assertOk()->assertExactJson([
            'id' => $m->id, 'machine_code' => $m->machine_code, 'is_demo' => true, 'status' => 'active']);
        $platform = $this->machine(true, ['machine_type' => 'compactor']);
        $this->getJson('/api/kiosk/machines/'.$platform->machine_code)->assertNotFound();
    }

    public function test_platform_locations_follow_the_same_audience_even_with_flag_off(): void
    {
        config(['platform.enabled' => true]);
        $loc = Location::create(['name' => 'Lobby']);
        $real = $this->machine(false, ['location_id' => $loc->id]);
        $demo = $this->machine(true, ['location_id' => $loc->id]);
        AppSetting::whereKey('demo_role')->update(['value' => ['enabled' => false]]);
        foreach ([['user', [$real->id]], ['demo', [$demo->id]], ['admin', [$real->id, $demo->id]]] as [$role, $ids]) {
            Sanctum::actingAs($this->member($role));
            $body = $this->getJson('/api/platform/locations?scope=all')->assertOk()->json();
            $this->assertSame($ids, collect($body['stations'])->flatMap(fn ($s) => collect($s['places'])->flatMap(fn ($p) => $p['machines']))->pluck('id')->all());
        }
        $this->withHeader('Authorization', 'Bearer invalid')->getJson('/api/platform/locations')->assertUnauthorized();
    }

    public function test_machine_class_locked_once_used_any_source(): void
    {
        $admin = $this->member('admin'); $u = $this->member();
        $unused = $this->machine(); $this->editClass($admin, $unused, true)->assertOk();
        foreach (['session', 'guest', 'generator', 'compactor', 'composter'] as $source) {
            $m = $this->machine(in_array($source, ['guest', 'compactor', 'composter']),
                ['machine_type' => in_array($source, ['compactor', 'composter']) ? $source : 'rvm']);
            if ($source === 'guest') $this->postJson('/api/hardware/session/start', ['machine_id' => $m->id])->assertOk();
            elseif (in_array($source, ['compactor', 'composter'], true)) {
                // Platform credits only reach an active demo owner with demo writes and ticks on (Tasks 10a/10b).
                \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
                $credit = app(PlatformCreditService::class);
                $row = $source === 'compactor'
                    ? $credit->creditCompactorBatch($this->member('demo'), $m, 1, 0, 0)
                    : $credit->creditComposterDeposit($this->member('demo'), $m, 1);
                $this->assertNotNull($row, $source.' credit must be permitted');
            }
            else {
                $s = $this->makeSession($u, $m);
                if ($source === 'generator') $s->update(['session_code' => 'DEMO-GENERATED']);
            }
            $this->assertSame(1, (int) $m->fresh()->activity_count, $source.' must mark first use');
            // Counter must continue to protect after the history row is purged.
            $m->sessions()->delete(); CompactorBatch::where('machine_id', $m->id)->delete(); ComposterDeposit::where('machine_id', $m->id)->delete();
            $this->editClass($admin, $m, !$m->is_demo)->assertStatus(422)->assertJsonPath('code', 'machine_class_locked');
            $this->putJson('/api/admin/machines/'.$m->id, ['name' => 'Renamed'])->assertOk();
        }
        $legacy = $this->machine(); $this->makeSession($u, $legacy);
        DB::table('rvm_machines')->where('id', $legacy->id)->update(['activity_count' => 0]);
        $this->editClass($admin, $legacy, true)->assertStatus(422)->assertJsonPath('code', 'machine_class_locked');
    }

    public function test_reclassify_vs_first_use_stale_snapshot(): void
    {
        $m = $this->machine(); $u = $this->member(); $admin = $this->member('admin');
        $this->stale(fn () => $this->start($u, $m)->assertOk(), fn () =>
            $this->editClass($admin, $m, true)->assertStatus(422)->assertJsonPath('code', 'machine_class_locked'));
        $this->assertFalse($m->fresh()->is_demo);
        $this->assertSame(1, (int) $m->fresh()->activity_count);
    }

    public function test_start_rechecks_machine_class_under_lock(): void
    {
        $m = $this->machine(true); $u = $this->member('demo'); $qr = $this->qr($u, $m);
        $this->stale(fn () => DB::table('rvm_machines')->where('id', $m->id)->update(['is_demo' => false]),
            fn () => $this->start($u, $m, $qr)->assertForbidden()->assertJsonPath('code', 'demo_account_real_machine'));
        $this->assertDatabaseCount('recycling_sessions', 0);
    }

    public function test_class_edit_vs_real_item_completion(): void
    {
        $m = $this->machine(); $u = $this->member(); $admin = $this->member('admin');
        $s = $this->makeSession($u, $m);
        $item = $s->items()->create(['machine_id' => $m->id, 'user_id' => $u->id, 'status' => SessionItem::DROPPED,
            'material' => 'plastic', 'confidence' => .95, 'quoted_points' => 5, 'is_mock' => false,
            'deposit_job_id' => 'verified-job', 'dropped_at' => now()]);
        $this->stale(function () use ($s, $item, $m) {
            $receipt = app(ItemCreditService::class)->credit($s, $item->id, $m);
            $this->assertSame(5, $receipt['credited_points']);
        }, fn () => $this->editClass($admin, $m, true)->assertStatus(422));
        $this->assertSame(5, app(ItemCreditService::class)->credit($s, $item->id, $m)['credited_points']);
        $this->assertSame(25, (int) $u->fresh()->total_points);
        $this->assertDatabaseCount('transactions', 1); $this->assertDatabaseCount('points_history', 1);
    }

    public function test_session_currency_snapshot_matrix(): void
    {
        foreach ([['user', false, 'real'], ['admin', false, 'real'], ['user', true, 'none'], ['admin', true, 'none'], ['demo', true, 'demo']] as [$role, $demo, $currency]) {
            $u = $this->member($role); $m = $this->machine($demo);
            $this->start($u, $m)->assertOk();
            $s = RecyclingSession::where('user_id', $u->id)->sole();
            $this->assertSame($currency, $s->credit_currency); $this->assertSame($demo, $s->is_demo);
            $this->assertSame($currency === 'demo' ? 7 : 0, $s->demo_start_points);
        }
        $m = $this->machine(true);
        $this->postJson('/api/hardware/session/start', ['machine_id' => $m->id])->assertOk();
        $this->assertSame('none', $m->sessions()->sole()->credit_currency);
    }

    public function test_demo_account_refused_on_real_machine(): void
    {
        $u = $this->member('demo'); $m = $this->machine(); $qr = $this->qr($u, $m, 'pending'); Sanctum::actingAs($u);
        $this->postJson('/api/qr/scan', ['token' => $qr->qr_token])->assertForbidden()->assertJsonPath('code', 'demo_account_real_machine');
        $this->assertNull($qr->fresh()->kiosk_token);
        $this->start($u, $m)->assertForbidden()->assertJsonPath('code', 'demo_account_real_machine');
        AppSetting::whereKey('demo_role')->update(['value' => ['enabled' => false]]);
        $this->start($u, $this->machine(true))->assertForbidden()->assertJsonPath('code', 'demo_paused');
        AppSetting::whereKey('demo_role')->update(['value' => ['enabled' => true, 'allow_user_ids' => [999999]]]);
        $this->start($u, $this->machine(true))->assertForbidden()->assertJsonPath('code', 'demo_paused');
        $this->assertDatabaseCount('recycling_sessions', 0);
    }

    public function test_new_response_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) foreach (['machine_class_locked', 'demo_account_real_machine', 'demo_paused', 'session_already_active'] as $key) {
            $this->assertTrue(app('translator')->has('messages.'.$key, $locale, false), "$locale/$key");
        }
    }
}
