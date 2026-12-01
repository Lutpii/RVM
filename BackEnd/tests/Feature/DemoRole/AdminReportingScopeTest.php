<?php

namespace Tests\Feature\DemoRole;

use App\Mail\{BinCollectionRequested, FormalReportGenerated};
use App\Models\{RvmMachine, CompactorBatch};
use App\Services\FormalReportService;
use Illuminate\Support\Facades\{DB, Cache, Mail};
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReadsExcelDownloads;

class AdminReportingScopeTest extends ReportingTestCase
{
    use ReadsExcelDownloads;

    public function test_points_sort_matches_displayed_currency_in_users_and_export(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $demoLow = $this->member('demo')->forceFill(['name' => 'PointsSort demo low', 'total_points' => 900, 'demo_total_points' => 10]);
        $demoHigh = $this->member('demo')->forceFill(['name' => 'PointsSort demo high', 'total_points' => 100, 'demo_total_points' => 90]);
        $realLow = $this->member()->forceFill(['name' => 'PointsSort real low', 'total_points' => 20, 'demo_total_points' => 800]);
        $realHigh = $this->member()->forceFill(['name' => 'PointsSort real high', 'total_points' => 80, 'demo_total_points' => 200]);
        foreach ([$demoLow, $demoHigh, $realLow, $realHigh] as $user) $user->save();

        foreach (['demo' => [$demoLow, $demoHigh], 'real' => [$realLow, $realHigh]] as $scope => $ascending) {
            foreach (['asc', 'desc'] as $direction) {
                $expected = $direction === 'asc' ? $ascending : array_reverse($ascending);
                $query = '?scope='.$scope.'&search=PointsSort&sort=total_points&direction='.$direction;
                $response = $this->getJson('/api/admin/users'.$query)->assertOk()->assertJsonPath('users.total', 2);
                $this->assertSame(array_map(fn ($u) => $u->id, $expected), array_column($response->json('users.data'), 'id'));
                $rows = array_slice($this->excelTable($this->get('/api/admin/users/export'.$query)), 1);
                $this->assertSame(array_map(fn ($u) => $u->name, $expected), array_column($rows, 1));
                $this->assertSame(array_map(fn ($u) => (int) ($scope === 'demo' ? $u->demo_total_points : $u->total_points), $expected),
                    array_map('intval', array_column($rows, 4)));
            }
        }
    }

    public function test_admin_views_reports_exports_and_alerts_respect_scope(): void
    {
        $admin = $this->member('admin');
        $real = $this->member();
        $demo = $this->member('demo');
        $this->activity($real, 'real');
        $this->activity($demo, 'real'); // converted owner's real history remains real
        foreach (['demo', 'prefix'] as $class) {
            $tx = $this->activity($real, $class, 'aluminum');
            $tx->forceFill(['demo_points_earned' => 7])->save();
        }
        $held = $this->activity($real, 'real', 'paper');
        foreach (['transactions' => $held->id, 'recycling_sessions' => $held->session_id] as $entity => $id) {
            DB::table('demo_data_annotations')->insert(['entity_type' => $entity, 'entity_id' => $id,
                'revision' => 1, 'classification' => 'quarantine', 'reason' => 'Needs review']);
        }
        foreach ([['real', false, 'R-1', 11], ['demo', true, 'DEMO-1', 22], ['quarantine', null, 'Q-1', 33]] as [$scope, $flag, $code, $points]) {
            $r = $this->voucher($real, $flag, $code);
            $r->forceFill(['points_spent' => $points])->save();
            if ($scope === 'quarantine') DB::table('demo_data_annotations')->insert([
                'entity_type' => 'reward_redemptions', 'entity_id' => $r->id, 'revision' => 1,
                'classification' => 'quarantine', 'reason' => 'Needs review']);
        }
        $this->voucher($real, null, 'UNRESOLVED');
        $realMachine = RvmMachine::rvmOnly()->where('is_demo', false)->firstOrFail();
        $realMachine->update(['plastic_level' => 95]);
        $demoMachine = RvmMachine::create(['machine_code' => 'REPORT-DEMO-BIN', 'name' => 'Demo bin',
            'is_demo' => true, 'plastic_level' => 99]);
        Cache::put('admin:dashboard:stats:real', ['total_transactions' => 999], 300);
        Sanctum::actingAs($admin);

        foreach ([['real', 2, 11], ['demo', 2, 22], ['quarantine', 1, 33]] as [$scope, $count, $spent]) {
            $stats = $this->getJson('/api/admin/stats?scope='.$scope)->assertOk()
                ->assertJsonPath('stats.total_transactions', $count)
                ->assertJsonPath('stats.total_points_given', fn ($n) => (int) $n === ($scope === 'demo' ? 14 : $count * 10))
                ->assertJsonStructure(['stats' => ['total_users', 'total_machines', 'active_users', 'full_bins', 'material_stats']]);
            $this->assertSame($scope === 'demo' ? [$demoMachine->id] : ($scope === 'real' ? [$realMachine->id] : []),
                array_column($stats->json('stats.full_bins'), 'id'));
            $this->getJson('/api/admin/transactions?scope='.$scope.'&per_page=15')->assertOk()
                ->assertJsonPath('transactions.total', $count)->assertJsonPath('summary.items', $count);
            $this->getJson('/api/admin/sessions?scope='.$scope)->assertOk()->assertJsonPath('sessions.total', $count);
            $this->getJson('/api/admin/redemptions?scope='.$scope)->assertOk()->assertJsonPath('redemptions.total', 1);
            $this->assertCount($count + 1, $this->excelTable($this->get('/api/admin/transactions/export?scope='.$scope)));
            $this->assertCount($count + 1, $this->excelTable($this->get('/api/admin/sessions/export?scope='.$scope)));
            $text = collect((new FormalReportService)->build(null, null, $scope)->getActiveSheet()->toArray())
                ->map(fn ($row) => implode('|', $row))->implode("\n");
            $this->assertStringContainsString('Data: '.__('messages.reporting_scope_'.$scope), $text);
            $this->assertStringContainsString('Total Points Redeemed ('.__('messages.reporting_scope_'.$scope).'): '.$spent, $text);
        }
        $this->getJson('/api/admin/stats')->assertOk()->assertJsonPath('stats.total_transactions', 2);
        $this->getJson('/api/admin/users?scope=demo')->assertOk()->assertJsonPath('users.total', 1);
        $this->getJson('/api/admin/users?scope=quarantine')->assertOk()->assertJsonPath('users.total', 0);
        $this->getJson('/api/admin/chart-data?scope=real')->assertOk()->assertJsonPath('breakdown.aluminum', 0);
        $this->getJson('/api/admin/chart-data?scope=demo')->assertOk()->assertJsonPath('breakdown.aluminum', 0.452);
        $this->getJson('/api/admin/stats?scope=all')->assertStatus(422);
        config(['services.pbt.notification_email' => 'collection@example.test']);
        $this->postJson('/api/admin/request-bin-collection?scope=demo')->assertOk()->assertJsonPath('affected', 1);
        Mail::assertSent(BinCollectionRequested::class, fn ($mail) => $mail->hasTo('collection@example.test')
            && $mail->machines->pluck('id')->all() === [$realMachine->id]);
        $realMachine->update(['plastic_level' => 0]);
        Mail::fake();
        $this->postJson('/api/admin/request-bin-collection')->assertStatus(422);
        Mail::assertNothingSent();
        Sanctum::actingAs($real);
        $this->getJson('/api/admin/stats?scope=demo')->assertForbidden();
    }

    public function test_platform_overview_and_activity_are_scoped_before_pagination(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $machine = RvmMachine::create(['machine_code' => 'REPORT-CMP', 'name' => 'Compactor', 'machine_type' => 'compactor']);
        foreach ([false, true] as $demo) {
            CompactorBatch::create(['machine_id' => $machine->id, 'plastic_count' => 1, 'aluminum_count' => 0,
                'points_earned' => $demo ? 100 : 10, 'carbon_kg' => $demo ? 9 : 2, 'is_demo' => $demo]);
        }
        foreach ([['real', 10, 2], ['demo', 100, 9], ['quarantine', 0, 0]] as [$scope, $points, $carbon]) {
            $this->getJson('/api/admin/platform/overview?scope='.$scope)->assertOk()
                ->assertJsonPath('kpis.points_issued', $points)->assertJsonPath('kpis.carbon_saved_kg', $carbon)
                ->assertJsonStructure(['kpis', 'carbon_7d', 'alerts'])->assertJsonMissingPath('scope.kpis');
            $this->getJson('/api/admin/platform/activity?type=compactor&scope='.$scope)->assertOk()
                ->assertJsonPath('activity.total', $scope === 'quarantine' ? 0 : 1);
        }
        $this->getJson('/api/admin/platform/overview')->assertOk()->assertJsonPath('kpis.points_issued', 10);
        $this->getJson('/api/admin/platform/overview?scope=all')->assertStatus(422);
    }

    public function test_real_telemetry_and_alerts_exclude_demo_batches_on_real_machine(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $machine = RvmMachine::create(['machine_code' => 'MIXED-CMP', 'name' => 'Mixed compactor', 'machine_type' => 'compactor']);
        foreach ([false, true] as $demo) {
            CompactorBatch::create(['machine_id' => $machine->id, 'plastic_count' => $demo ? 9 : 1,
                'aluminum_count' => 0, 'non_target_count' => $demo ? 1 : 0, 'points_earned' => 10,
                'carbon_kg' => 1, 'is_demo' => $demo]);
        }
        $this->getJson('/api/admin/platform/machines/'.$machine->id.'?scope=real')->assertOk()
            ->assertJsonPath('telemetry.items_today', 1)->assertJsonPath('telemetry.non_target_today', 0)
            ->assertJsonCount(1, 'recent')->assertJsonMissing(['code' => 'non_target_paused']);
        $this->getJson('/api/admin/platform/overview?scope=real')->assertOk()->assertJsonMissing(['code' => 'non_target_paused']);
        $this->getJson('/api/admin/platform/machines/'.$machine->id.'?scope=demo')->assertOk()
            ->assertJsonPath('telemetry.items_today', 9)->assertJsonCount(1, 'recent');
    }

    public function test_formal_email_and_download_carry_selected_scope(): void
    {
        Sanctum::actingAs($this->member('admin'));
        $owner = $this->member();
        $real = $this->activity($owner, 'real');
        $demo = $this->activity($owner, 'prefix');
        $this->postJson('/api/admin/export-excel/email', ['email' => 'report@example.test', 'scope' => 'demo'])->assertOk();
        Mail::assertSent(FormalReportGenerated::class, function ($mail) use ($demo) {
            $path = tempnam(sys_get_temp_dir(), 'report');
            try {
                file_put_contents($path, $mail->xlsxContents);
                $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
                $rows = $sheet->toArray();
                $text = collect($rows)->map(fn ($r) => implode('|', $r))->implode("\n");
                $this->assertStringContainsString('Data: Simulated', $text);
                $header = array_search('ID', array_column($rows, 0), true);
                $this->assertSame([$demo->id], array_map('intval', array_column(array_slice($rows, $header + 1), 0)));
                return $mail->hasTo('report@example.test');
            } finally { @unlink($path); }
        });
        $sheet = $this->excelSheet($this->get('/api/admin/export-excel?scope=demo'));
        $this->assertSame('Data: Simulated', $sheet->getCell('A5')->getValue());
    }

    public function test_reporting_copy_exists_in_all_locales(): void
    {
        foreach (['en', 'my', 'id'] as $locale) {
            foreach (['reporting_scope_real', 'reporting_scope_demo', 'reporting_scope_quarantine', 'history_demo_points', 'reporting_simulated_rm'] as $key) {
                $this->assertTrue(app('translator')->has('messages.'.$key, $locale, false), $locale.':'.$key);
            }
        }
    }

    public function test_scope_survives_pagination_and_unresolved_is_counted_separately(): void
    {
        $admin = $this->member('admin');
        $user = $this->member();
        $this->voucher($user, null, 'PENDING-REVIEW');
        $quarantined = $this->voucher($user, null, 'QUARANTINED');
        DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions', 'entity_id' => $quarantined->id,
            'revision' => 1, 'classification' => 'quarantine', 'reason' => 'Needs review']);
        $this->activity($user, 'real');
        for ($i = 0; $i < 16; $i++) $this->activity($user, 'prefix');
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/stats')->assertOk()->assertJsonPath('stats.unresolved_redemptions', 1)
            ->assertJsonPath('stats.quarantined_redemptions', 1)->assertJsonPath('stats.total_transactions', 1);
        foreach (['transactions', 'sessions'] as $table) {
            $response = $this->getJson('/api/admin/'.$table.'?scope=demo&per_page=15')->assertOk()
                ->assertJsonPath($table.'.total', 16)->assertJsonCount(15, $table.'.data');
            $next = $response->json($table.'.next_page_url');
            $this->assertStringContainsString('scope=demo', $next);
            $this->getJson($next)->assertOk()->assertJsonPath($table.'.total', 16)->assertJsonCount(1, $table.'.data');
        }
    }
}
