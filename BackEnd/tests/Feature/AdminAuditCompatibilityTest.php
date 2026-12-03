<?php

namespace Tests\Feature;

use App\Mail\FormalReportGenerated;
use App\Models\AdminLog;
use App\Models\User;
use App\Services\DemoDataGenerator;
use App\Services\DemoSources;
use App\Support\AdminAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAuditCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertContains(DB::connection()->getDatabaseName(), [
            'rvm_db_test_demo_codex', 'rvm_db_test_demo_claude',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function user(string $name, string $role = 'user'): User
    {
        return User::create(['name' => $name, 'email' => $name . '@example.test',
            'role' => $role, 'is_verified' => 1, 'total_points' => 0]);
    }

    public function test_audit_retention(): void
    {
        $admin = $this->user('OriginalAdmin', 'admin');
        $target = $this->user('Target');
        $extra = ['before' => ['name' => 'Target'], 'after' => ['name' => 'Renamed'],
            'operation_id' => 'op-123', 'episode_id' => 45, 'command_id' => 67];
        DB::transaction(function () use ($admin, $target, $extra) {
            User::whereIn('id', [$admin->id, $target->id])->orderBy('id')->lockForUpdate()->get();
            $target->update(['name' => 'Renamed']);
            AdminAudit::record($admin, 'update_user', 'user', $target->id,
                'Renamed target', $extra, ['updateUser', ['name' => 'Target']]);
        });
        $this->assertDatabaseCount('admin_logs', 1);
        $this->assertDatabaseCount('operational_audit_logs', 1);
        $row = DB::table('operational_audit_logs')->sole();
        $this->assertSame('admin:' . $admin->id, $row->principal);
        $this->assertSame($admin->id, (int) $row->actor_id);
        $this->assertSame('update_user', $row->action);
        $this->assertNotNull($row->created_at);
        $details = json_decode($row->details, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($admin->id, $details['original_actor_id']);
        // Legacy admins with a null account_role still retain their effective role.
        $this->assertEquals(['id' => $admin->id, 'name' => 'OriginalAdmin', 'account_role' => 'admin'], $details['actor_snapshot']);
        $this->assertSame('user', $details['target_type']);
        $this->assertSame($target->id, $details['target_id']);
        $this->assertSame($extra['before'], $details['before']);
        $this->assertSame($extra['after'], $details['after']);
        $this->assertEquals($extra, $details['extra']);
        $this->assertSame('Renamed target', $details['message']);
        $this->assertSame('updateUser', $details['message_key']);
        $this->assertSame(['name' => 'Target'], $details['params']);
        $this->assertEquals(array_merge(['message' => 'Renamed target'], $extra,
            ['message_key' => 'updateUser', 'params' => ['name' => 'Target']]),
            json_decode(AdminLog::sole()->details, true, 512, JSON_THROW_ON_ERROR));
        $admin->update(['name' => 'LaterAdmin']);
        $target->delete();
        $admin->delete();
        $this->assertDatabaseCount('admin_logs', 0);
        $this->assertEquals($row, DB::table('operational_audit_logs')->sole());

        // Manifest ownership never makes permanent evidence disposable, including
        // older operational rows which do not have an actor snapshot.
        $generated = $this->user('Generated');
        $generated->forceFill(['account_role' => 'demo'])->save();
        $sources = app(DemoSources::class);
        $run = $sources->run('audit-retention', 'cli', 42, now(), now());
        $source = $sources->reserve($run, 'audit-generated-user', 'users');
        $sources->attach($source, $generated->id);
        $auditId = DB::table('operational_audit_logs')->insertGetId([
            'principal' => 'admin:' . $generated->id, 'actor_id' => $generated->id,
            'action' => 'legacy_operation', 'details' => '{}', 'created_at' => now(),
        ]);
        $auditSource = $sources->reserve($run, 'audit-generated-evidence', 'operational_audit_logs');
        $sources->attach($auditSource, $auditId);
        $before = DB::table('operational_audit_logs')->orderBy('id')->get()->toJson();
        $keys = DB::table('demo_source_keys')->orderBy('id')->get()->toJson();
        foreach ([1, 2] as $attempt) {
            $result = app(DemoDataGenerator::class)->purge();
            $this->assertSame(0, $result['users']);
            $this->assertSame(1, $result['retained_accounts']);
            $this->assertNotNull($generated->fresh());
            $this->assertSame($before, DB::table('operational_audit_logs')->orderBy('id')->get()->toJson());
            $this->assertSame($keys, DB::table('demo_source_keys')->orderBy('id')->get()->toJson());
        }
    }

    public function test_audit_failure_rolls_back_operation_and_both_logs(): void
    {
        $admin = $this->user('RollbackAdmin', 'admin');
        $target = $this->user('RollbackTarget');
        // Fail at the actual legacy insert boundary, after the durable write.
        $event = 'eloquent.creating: ' . AdminLog::class;
        Event::listen($event, function () { throw new \RuntimeException('legacy insert failed'); });
        $failure = null;
        try {
            DB::transaction(function () use ($admin, $target) {
                User::whereIn('id', [$admin->id, $target->id])->orderBy('id')->lockForUpdate()->get();
                $target->update(['name' => 'Must roll back']);
                AdminAudit::record($admin, 'update_user', 'user', $target->id, 'Changed');
            });
        } catch (\RuntimeException $e) {
            $failure = $e->getMessage();
        } finally {
            Event::forget($event);
        }
        $this->assertSame('legacy insert failed', $failure);
        $this->assertSame('RollbackTarget', $target->fresh()->name);
        $this->assertDatabaseCount('admin_logs', 0);
        $this->assertDatabaseCount('operational_audit_logs', 0);
    }

    public function test_audit_rejects_invalid_json_before_writing_either_log(): void
    {
        $admin = $this->user('JsonAdmin', 'admin');
        try {
            AdminAudit::record($admin, 'update_user', 'user', $admin->id, "invalid\xB1");
            $this->fail('Invalid evidence must fail serialization.');
        } catch (\JsonException $e) {
            $this->assertDatabaseCount('admin_logs', 0);
            $this->assertDatabaseCount('operational_audit_logs', 0);
        }
    }

    public function test_legacy_audit_matrix(): void
    {
        config(['platform.enabled' => true]);
        $admin = $this->user('LegacyAdmin', 'admin');
        Sanctum::actingAs($admin, ['*']);
        $settings = ['plastic' => 4, 'aluminum' => 6, 'points_plastic' => 9, 'points_aluminum' => 12];
        $saved = $this->putJson('/api/admin/compactor-settings', $settings)->assertOk()->assertJsonPath('success', true);
        $log = AdminLog::where('action', 'update_compactor_settings')->sole();
        $details = json_decode($log->details, true);
        $this->assertSame('compactorSettingsChanges', $details['message_key']);
        $this->assertEquals($settings, $details['new']);
        $this->assertEquals($settings, $details['params']['new']);
        $this->assertArrayHasKey('old', $details);
        $noop = $this->putJson('/api/admin/compactor-settings', array_map('strval', $settings))->assertOk();
        $this->assertSame($saved->json(), $noop->json());
        $this->assertSame(1, AdminLog::where('action', 'update_compactor_settings')->count());
        $cash = ['points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000];
        foreach ([1, 2] as $attempt) {
            $this->putJson('/api/admin/cash-redeem-settings', $cash)->assertOk()->assertJson(['success' => true, 'settings' => $cash]);
            $log = AdminLog::where('action', 'update_cash_redeem_settings')->latest('id')->firstOrFail();
            $this->assertEquals(['message' => 'Updated cash redeem settings', 'message_key' => 'cashSettings', 'params' => []], json_decode($log->details, true));
        }
        // The alias intentionally audits even equivalent saves.
        $this->assertSame(2, AdminLog::where('action', 'update_cash_redeem_settings')->count());

        $response = $this->postJson('/api/admin/machines', ['machine_code' => 'AUDIT', 'name' => 'Audit station',
            'location_id' => null, 'machine_types' => ['rvm', 'compactor', 'composter']])->assertCreated()->assertJsonPath('success', true);
        $this->assertCount(3, $response->json('machines'));
        foreach ($response->json('machines') as $machine) {
            $log = AdminLog::where('action', 'create_machine')->where('target_id', $machine['id'])->sole();
            $this->assertSame('machine', $log->target_type);
            $details = json_decode($log->details, true);
            $this->assertSame('Created machine: Audit station', $details['message']);
            $this->assertSame('createMachine', $details['message_key']);
            $this->assertSame(['name' => 'Audit station'], $details['params']);
            $this->assertNull($details['before']);
            $this->assertSame($machine['id'], $details['after']['id']);
        }

        // Exports historically log without an enclosing user-lock transaction.
        $this->assertDatabaseCount('operational_audit_logs', 3);
        $operationalBeforeExports = DB::table('operational_audit_logs')->orderBy('id')->get()->toJson();
        $baseline = DB::transactionLevel();
        $exportLevels = [];
        Event::listen('eloquent.creating: ' . AdminLog::class, function ($log) use (&$exportLevels) {
            if (in_array($log->action, ['export_csv', 'email_formal_report'], true)) $exportLevels[] = DB::transactionLevel();
        });
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = strtolower($query->sql); });
        foreach ([['users', 'users', 'exportUsers'], ['sessions', 'sessions', 'exportSessions'],
            ['transactions', 'transactions', 'exportTransactions'], ['detection-logs', 'detection_logs', 'exportDetections'],
            ['logs', 'admin_logs', 'exportAudit'], ['redemptions', 'reward_redemptions', 'exportRedemptions'],
            ['export-excel', 'transactions', 'exportReport']] as [$path, $type, $key]) {
            $count = AdminLog::count();
            $response = $this->get('/api/admin/' . $path . ($path === 'export-excel' ? '' : '/export'));
            $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertNotEmpty($response->streamedContent());
            $this->assertSame($count + 1, AdminLog::count());
            $log = AdminLog::latest('id')->firstOrFail();
            $this->assertSame('export_csv', $log->action);
            $this->assertSame($type, $log->target_type);
            $details = json_decode($log->details, true);
            $this->assertSame($key, $details['message_key']);
            $this->assertNotEmpty($details['message']);
            $this->assertArrayHasKey('params', $details);
        }
        $this->postJson('/api/admin/export-excel/email', ['email' => 'report@example.test'])
            ->assertOk()->assertJsonPath('success', true);
        Mail::assertSent(FormalReportGenerated::class, fn ($mail) => $mail->hasTo('report@example.test') && count($mail->attachments()) === 1);
        $log = AdminLog::where('action', 'email_formal_report')->sole();
        $details = json_decode($log->details, true);
        $this->assertSame('emailReport', $details['message_key']);
        $this->assertEquals(['period' => 'earliest to latest', 'email' => 'report@example.test'], $details['params']);
        $this->assertSame(array_fill(0, 8, $baseline), $exportLevels);
        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, '`users`') && str_contains($sql, 'for update'))));
        $this->assertSame($operationalBeforeExports, DB::table('operational_audit_logs')->orderBy('id')->get()->toJson());
    }
}
