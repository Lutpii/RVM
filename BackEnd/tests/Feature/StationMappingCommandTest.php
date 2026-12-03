<?php

namespace Tests\Feature;

use App\Models\{AdminLog, Location, RvmMachine, Transaction};
use Illuminate\Support\Facades\{Artisan, DB};
use Tests\Feature\DemoRole\DemoMachineTestCase;

class StationMappingCommandTest extends DemoMachineTestCase
{
    private array $files = [];
    private string $output = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMockingConsoleOutput();
    }

    protected function beforeRefreshingDatabase(): void
    {
        parent::beforeRefreshingDatabase();
        $this->assertContains(DB::connection()->getDatabaseName(), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) @unlink($file);
        parent::tearDown();
    }

    private function inventory(): array
    {
        $machines = [];
        foreach (['RVM-001', 'RVM-002', 'RVM-DSME', 'CMP-DSME', 'RVM-PEKAN', 'CMP-PEKAN', 'CPS-PEKAN',
            'RVM-DEMO', 'RVM-UMY-01-RVM', 'UNRELATED'] as $i => $code) {
            $station = Location::create(['name' => 'Duplicate name', 'spot' => 'Original '.$i,
                'latitude' => 4, 'longitude' => 102]);
            $machines[$code] = $this->machine($i >= 3, ['machine_code' => $code,
                'machine_type' => str_starts_with($code, 'CMP') ? 'compactor' : (str_starts_with($code, 'CPS') ? 'composter' : 'rvm'),
                'location_id' => $station->id, 'location_name' => 'Machine spot '.$i,
                'latitude' => $i === 1 ? null : 3, 'longitude' => $i === 1 ? null : 101 + $i / 100]);
        }
        DB::table('rvm_machines')->where('id', $machines['RVM-001']->id)->update(['api_key_hash' => 'NEVER-EXPORT-THIS']);
        return $machines;
    }

    private function report(): array
    {
        $this->assertSame(0, $this->command(['--report' => true]), $this->output);
        $this->assertJson($this->output);
        return json_decode($this->output, true, 512, JSON_THROW_ON_ERROR);
    }

    private function file(array $mapping): string
    {
        $file = tempnam(storage_path('framework/testing'), 'station-map-');
        $this->files[] = $file;
        file_put_contents($file, json_encode($mapping, JSON_THROW_ON_ERROR));
        return $file;
    }

    private function reviewed(array $report): array
    {
        foreach ($report['groups'] as &$group) $group['pin_reviewed'] = true;
        return $report;
    }

    private function apply(string $file, int $admin, array $options = []): int
    {
        return $this->command($options + ['--apply' => $file, '--confirm' => true, '--admin-id' => $admin]);
    }

    private function command(array $options): int
    {
        $result = Artisan::call('rvm:stations', $options);
        $this->output = Artisan::output();
        return $result;
    }

    private function rows(string $table): array
    {
        return DB::table($table)->orderBy($table === 'app_settings' ? 'key' : 'id')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function test_mapping_report_flags_null_and_conflicting_pins(): void
    {
        $machines = $this->inventory();
        $before = [$this->rows('locations'), $this->rows('rvm_machines'), $this->rows('app_settings')];
        $report = $this->report();
        $this->assertSame(1, $report['version']);
        $this->assertCount(4, $report['groups']);
        $groups = array_column($report['groups'], null, 'key');
        $this->assertSame([$machines['RVM-001']->id], $groups['gambang']['machine_ids']);
        $this->assertSame('UMPSA Gambang', $groups['gambang']['station']['name']);
        $this->assertSame('FKOM, Main Lobby', $groups['gambang']['station']['spot']);
        $this->assertEquals(3, $groups['gambang']['station']['latitude']);
        $this->assertEquals(101, $groups['gambang']['station']['longitude']);
        $this->assertSame('missing_pin', $groups['pekan']['pin_status']);
        $this->assertFalse($groups['pekan']['pin_reviewed']);
        $this->assertSame('FTKEE, 2nd Floor', $groups['pekan']['station']['spot']);
        $this->assertSame('conflicting_pins', $groups['dsme']['pin_status']);
        $this->assertFalse($groups['dsme']['pin_reviewed']);
        $this->assertNull($groups['dsme']['station']['latitude']);
        $this->assertCount(2, $groups['dsme']['pin_candidates']);
        $this->assertSame('simulated_no_pin', $groups['pekan_hub']['pin_status']);
        $this->assertNull($groups['pekan_hub']['station']['longitude']);
        $this->assertSame([$machines['RVM-DEMO']->id, $machines['RVM-UMY-01-RVM']->id, $machines['UNRELATED']->id], $report['keep_machine_ids']);
        $this->assertSame($before, [$this->rows('locations'), $this->rows('rvm_machines'), $this->rows('app_settings')]);
        $this->assertStringNotContainsString('NEVER-EXPORT-THIS', json_encode($report));
        $this->assertDatabaseCount('operational_audit_logs', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_apply_repeat_preserves_history_classification(): void
    {
        $machines = $this->inventory();
        $admin = $this->member('admin'); $user = $this->member();
        $session = $this->makeSession($user, $machines['RVM-DSME']);
        $this->qr($user, $machines['RVM-DSME']);
        Transaction::create(['session_id' => $session->id, 'machine_id' => $machines['RVM-DSME']->id,
            'user_id' => $user->id, 'material_selected' => 'plastic', 'points_earned' => 5]);
        $history = [$this->rows('recycling_sessions'), $this->rows('transactions'), $this->rows('qr_sessions'), $this->rows('users')];
        $originals = $this->rows('rvm_machines'); $stations = $this->rows('locations');
        $mapping = $this->reviewed($this->report());
        // Select an existing station by ID; all names are identical and must never be used as identity.
        $mapping['groups'][2]['location_id'] = $machines['CMP-DSME']->location_id;
        $file = $this->file($mapping);
        config(['platform.enabled' => false]);
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
        $this->assertSame('applied', json_decode($this->output, true)['status']);
        $this->assertSame($history, [$this->rows('recycling_sessions'), $this->rows('transactions'), $this->rows('qr_sessions'), $this->rows('users')]);
        $targets = [];
        foreach (['RVM-001' => ['UMPSA Gambang', 'FKOM, Main Lobby'], 'RVM-002' => ['UMPSA Pekan', 'FTKEE, 2nd Floor'],
            'RVM-DSME' => ['DSME Puchong', null], 'CMP-DSME' => ['DSME Puchong', null],
            'RVM-PEKAN' => ['UMPSA Pekan Hub', null], 'CMP-PEKAN' => ['UMPSA Pekan Hub', null], 'CPS-PEKAN' => ['UMPSA Pekan Hub', null]] as $code => [$name, $spot]) {
            $location = $machines[$code]->fresh()->location;
            $this->assertSame($name, $location->name); $this->assertSame($spot, $location->spot);
            $targets[$code] = $location->id;
            if (str_contains($code, 'PEKAN')) $this->assertNull($location->latitude);
        }
        $this->assertSame($targets['RVM-DSME'], $targets['CMP-DSME']);
        $this->assertSame($machines['CMP-DSME']->location_id, $targets['RVM-DSME']);
        $this->assertSame($targets['RVM-PEKAN'], $targets['CMP-PEKAN']);
        $this->assertSame($targets['RVM-PEKAN'], $targets['CPS-PEKAN']);
        $this->assertNotSame($targets['RVM-002'], $targets['RVM-PEKAN']);
        foreach ($originals as $before) {
            $after = (array) DB::table('rvm_machines')->find($before['id']);
            if (in_array($before['machine_code'], ['RVM-DEMO', 'RVM-UMY-01-RVM', 'UNRELATED'])) $this->assertSame($before, $after);
            unset($before['location_id'], $before['updated_at'], $after['location_id'], $after['updated_at']);
            $this->assertSame($before, $after);
        }
        $this->assertSame(count($stations) + 3, Location::count()); // No source station deletion/name merge.
        $audit = json_decode(DB::table('operational_audit_logs')->sole()->details, true);
        $this->assertSame($admin->id, $audit['original_actor_id']);
        $this->assertEquals($mapping['before'], $audit['before']);
        $this->assertSame('messages.admin_station_mapping_applied', $audit['message_key']);
        $this->assertDatabaseCount('admin_logs', 1);
        $after = [$this->rows('locations'), $this->rows('rvm_machines'), $this->rows('operational_audit_logs'), $this->rows('admin_logs')];
        config(['platform.enabled' => true]);
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
        $this->assertSame('no_op', json_decode($this->output, true)['status']);
        $this->assertSame($after, [$this->rows('locations'), $this->rows('rvm_machines'), $this->rows('operational_audit_logs'), $this->rows('admin_logs')]);
        foreach (['en', 'my', 'id'] as $locale) $this->assertTrue(app('translator')->has('messages.admin_station_mapping_applied', $locale, false));
    }

    public function test_apply_failure_rolls_back_audit(): void
    {
        $this->inventory(); $admin = $this->member('admin');
        $file = $this->file($this->reviewed($this->report()));
        $before = [$this->rows('locations'), $this->rows('rvm_machines')];
        AdminLog::creating(fn () => throw new \RuntimeException('private audit failure'));
        try { $this->assertSame(1, $this->apply($file, $admin->id)); }
        finally { AdminLog::flushEventListeners(); }
        $this->assertStringNotContainsString('private audit failure', $this->output);
        $this->assertSame($before, [$this->rows('locations'), $this->rows('rvm_machines')]);
        $this->assertDatabaseCount('admin_logs', 0); $this->assertDatabaseCount('operational_audit_logs', 0);
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
    }

    public function test_apply_refuses_unreviewed_invalid_or_stale_ids_without_writes(): void
    {
        $machines = $this->inventory(); $admin = $this->member('admin');
        $report = $this->report(); $reviewed = $this->reviewed($report);
        $bad = [$report];
        $m = $reviewed; $m['groups'][0]['machine_ids'] = [$machines['UNRELATED']->id]; $bad[] = $m;
        $m = $reviewed; $m['groups'][0]['location_id'] = 999999; $bad[] = $m;
        $m = $reviewed; $m['groups'][0]['location_id'] = $machines['RVM-DEMO']->location_id; $bad[] = $m;
        $m = $reviewed; $m['groups'][3]['station']['latitude'] = 3; $m['groups'][3]['station']['longitude'] = 101; $bad[] = $m;
        $m = $reviewed; $m['groups'][0]['station']['latitude'] = 91; $bad[] = $m;
        $m = $reviewed; $m['groups'][0]['station']['longitude'] = null; $bad[] = $m;
        $m = $reviewed; $m['groups'][1]['machine_ids'] = $m['groups'][0]['machine_ids']; $bad[] = $m;
        $m = $reviewed; unset($m['before']['machines'][0]); $bad[] = $m;
        $m = $reviewed; $m['groups'][0]['station']['name'] = 'Unreviewed destination'; $bad[] = $m;
        $before = [$this->rows('locations'), $this->rows('rvm_machines')];
        foreach ($bad as $mapping) {
            $this->assertSame(1, $this->apply($this->file($mapping), $admin->id));
            $this->assertSame($before, [$this->rows('locations'), $this->rows('rvm_machines')]);
            $this->assertDatabaseCount('operational_audit_logs', 0); $this->assertDatabaseCount('admin_logs', 0);
        }
        $file = $this->file($reviewed);
        $machines['RVM-001']->update(['latitude' => 3.5]);
        $this->assertSame(1, $this->apply($file, $admin->id));
        $this->assertDatabaseCount('operational_audit_logs', 0);
    }

    public function test_confirmation_authorization_pause_and_repeat_drift_guards(): void
    {
        $this->inventory(); $admin = $this->member('admin'); $visitor = $this->member();
        $file = $this->file($this->reviewed($this->report()));
        $before = [$this->rows('locations'), $this->rows('rvm_machines')];
        foreach ([['--apply' => $file], ['--apply' => $file, '--confirm' => true],
            ['--apply' => $file, '--confirm' => true, '--admin-id' => $visitor->id],
            ['--report' => true, '--apply' => $file, '--confirm' => true, '--admin-id' => $admin->id]] as $args) {
            $this->assertSame(1, $this->command($args));
        }
        $admin->update(['account_status' => 'suspended']);
        $this->assertSame(1, $this->apply($file, $admin->id));
        $admin->update(['account_status' => 'active']);
        DB::table('app_settings')->where('key', 'ops')->update(['value' => json_encode(['paused' => true])]);
        $this->assertSame(1, $this->apply($file, $admin->id));
        $this->assertSame($before, [$this->rows('locations'), $this->rows('rvm_machines')]);
        $this->assertDatabaseCount('operational_audit_logs', 0);
        DB::table('app_settings')->where('key', 'ops')->update(['value' => json_encode(['paused' => false])]);
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
        $this->assertSame(1, $this->apply($file, $visitor->id)); // Authorization before replay.
        Location::where('name', 'UMPSA Gambang')->update(['spot' => 'Changed later']);
        $this->assertSame(1, $this->apply($file, $admin->id)); // Never overwrite a post-apply correction.
        $this->assertDatabaseCount('operational_audit_logs', 1);
    }

    public function test_apply_uses_current_station_rows_inside_an_existing_snapshot(): void
    {
        $machines = $this->inventory(); $admin = $this->member('admin');
        $id = $machines['RVM-001']->location_id;
        Location::whereKey($id)->update(['name' => 'UMPSA Gambang', 'spot' => 'FKOM, Main Lobby', 'latitude' => 3, 'longitude' => 101]);
        $file = null;
        $this->stale(function () use ($id, &$file) {
            Location::whereKey($id)->update(['name' => 'Concurrent station correction']);
            $mapping = $this->reviewed($this->report());
            $mapping['groups'][0]['location_id'] = $id;
            $file = $this->file($mapping);
        }, function () use ($admin, &$file, $id) {
            $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
            $after = json_decode(DB::table('operational_audit_logs')->where('action', 'map_stations')->sole()->details, true)['after'];
            $this->assertSame('UMPSA Gambang', collect($after['locations'])->firstWhere('id', $id)['name']);
            $this->assertSame('UMPSA Gambang', Location::whereKey($id)->lockForUpdate()->first()->name);
        });
    }

    public function test_apply_holds_ordered_locks_through_both_audits(): void
    {
        $machines = $this->inventory(); $admin = $this->member('admin');
        $file = $this->file($this->reviewed($this->report()));
        config(['database.connections.mapping_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('mapping_peer'); $peer->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $queries = []; $blocked = [];
        DB::listen(function ($query) use (&$queries) {
            if ($query->connectionName === 'mysql') $queries[] = strtolower($query->sql);
        });
        AdminLog::creating(function ($log) use ($peer, $admin, $machines, &$blocked) {
            if ($log->action !== 'map_stations') return;
            foreach (['users' => $admin->id, 'rvm_machines' => $machines['RVM-001']->id, 'locations' => $machines['RVM-001']->location_id] as $table => $id) {
                try {
                    $peer->transaction(fn () => $peer->table($table)->where('id', $id)->lockForUpdate()->first());
                    $this->fail('Lock released before the legacy audit: '.$table);
                } catch (\Illuminate\Database\QueryException $e) {
                    $this->assertSame(1205, (int) $e->errorInfo[1]); $blocked[] = $table;
                }
            }
        });
        try { $this->assertSame(0, $this->apply($file, $admin->id), $this->output); }
        finally { AdminLog::flushEventListeners(); DB::purge('mapping_peer'); }
        $this->assertSame(['users', 'rvm_machines', 'locations'], $blocked);
        $locks = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'for update')));
        $this->assertStringContainsString('`app_settings`', $locks[0]);
        $this->assertStringContainsString('`users`', $locks[1]);
        $this->assertStringContainsString('`rvm_machines`', $locks[2]);
        $this->assertStringContainsString('order by `id` asc', $locks[2]);
        $this->assertStringContainsString('`locations`', $locks[3]);
        $this->assertStringContainsString('order by `id` asc', $locks[3]);
        $this->assertDatabaseCount('operational_audit_logs', 1); $this->assertDatabaseCount('admin_logs', 1);
    }

    public function test_powershell_utf8_report_and_reformatted_replay_have_one_effect(): void
    {
        $this->inventory(); $admin = $this->member('admin');
        $mapping = $this->reviewed($this->report()); $file = $this->file($mapping);
        file_put_contents($file, '{invalid JSON');
        $before = [$this->rows('locations'), $this->rows('rvm_machines')];
        $this->assertSame(1, $this->apply($file, $admin->id));
        $this->assertSame('invalid_json', json_decode($this->output, true)['error']);
        $this->assertSame($before, [$this->rows('locations'), $this->rows('rvm_machines')]);
        // Windows PowerShell Set-Content -Encoding UTF8 writes a UTF-8 BOM.
        file_put_contents($file, "\xEF\xBB\xBF".json_encode($mapping, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
        file_put_contents($file, json_encode(array_reverse($mapping, true), JSON_THROW_ON_ERROR));
        $this->assertSame(0, $this->apply($file, $admin->id), $this->output);
        $this->assertSame('no_op', json_decode($this->output, true)['status']);
        $this->assertDatabaseCount('operational_audit_logs', 1); $this->assertDatabaseCount('admin_logs', 1);
    }
}
