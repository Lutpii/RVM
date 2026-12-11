<?php

namespace Tests\Feature;

use App\Support\MigrationGuards;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class PostDemoMigrationRecoveryTest extends TestCase
{
    public static function recoverableMigrations(): array
    {
        return ['station_spot' => ['2026_12_03_000001_add_spot_to_locations_table.php'],
            'fractional_bins' => ['2026_12_06_000001_change_bin_levels_to_decimal.php'],
            'bin_alerts' => ['2026_12_06_000002_create_bin_alert_episodes_table.php'],
            'voucher_expiry' => ['2026_12_04_000001_add_expires_at_to_reward_redemptions_table.php'],
            'reward_categories' => ['2026_12_04_000002_create_reward_categories_table.php'],
            'point_notices' => ['2026_12_05_000001_create_point_notices_table.php']];
    }

    /** @dataProvider recoverableMigrations */
    public function test_completed_ddl_without_ledger_row_recovers(string $file): void
    {
        $this->recover($file, false);
    }

    /** @dataProvider recoverableMigrations */
    public function test_partial_ddl_recovers(string $file): void
    {
        $this->recover($file, true);
    }

    private function recover(string $file, bool $partial): void
    {
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertContains(config('database.connections.mysql.database'), ['rvm_db_test_demo_codex', 'rvm_db_test_demo_claude']);
        if (str_contains($file, 'create_point_notices')) {
            $this->recoverPointNotices($file, $partial);
            return;
        }
        if (str_contains($file, 'create_reward_categories')) {
            $this->recoverRewardCategories($file, $partial);
            return;
        }
        if (str_contains($file, 'create_bin_alert_episodes')) {
            $this->recoverAlerts($file, $partial);
            return;
        }
        if (str_contains($file, 'add_expires_at_to_reward_redemptions')) {
            $this->recoverVoucherExpiry($file, $partial);
            return;
        }
        if (str_contains($file, 'change_bin_levels_to_decimal')) {
            $this->recoverBins($file, $partial);
            return;
        }
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->first();
        $this->assertNotNull($original, 'Every recovery case must have a real migration.');
        $id = DB::table('locations')->insertGetId(['name' => 'Recovery snapshot', 'spot' => 'Keep spot', 'latitude' => '1.1234567', 'longitude' => '100.7654321']);
        $auditId = DB::table('operational_audit_logs')->insertGetId(['principal' => 'migration-recovery',
            'actor_id' => null, 'action' => 'recovery_fixture', 'created_at' => now(),
            'details' => json_encode(['original_actor_id' => 123, 'before' => ['name' => 'Original station'],
                'after' => ['id' => $id, 'latitude' => '1.1234567'], 'operation_id' => 'preserve-snapshot'], JSON_THROW_ON_ERROR)]);
        $auditBefore = DB::table('operational_audit_logs')->where('id', $auditId)->first();
        $metadata = $this->metadata();
        try {
            DB::table('migrations')->where('migration', $name)->delete();
            if ($partial) Schema::table('locations', fn ($table) => $table->dropColumn('spot'));
            $this->artisan('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true])->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $this->assertEquals($metadata, $this->metadata());
            $row = DB::table('locations')->where('id', $id)->first();
            $this->assertSame('Recovery snapshot', $row->name);
            $this->assertSame('1.1234567', $row->latitude);
            $this->assertSame('100.7654321', $row->longitude);
            $this->assertSame($partial ? null : 'Keep spot', $row->spot);
            $this->assertEquals($auditBefore, DB::table('operational_audit_logs')->where('id', $auditId)->first());
            DB::table('locations')->where('id', $id)->update(['spot' => 'Writable after recovery']);
            $this->assertSame('Writable after recovery', DB::table('locations')->where('id', $id)->value('spot'));
            $this->assertTrue(MigrationGuards::hasForeignKey('rvm_machines', 'rvm_machines_location_id_foreign'));
            $this->assertFalse(MigrationGuards::hasForeignKey('rvm_machines', 'missing_fk'));
            $this->assertFalse(MigrationGuards::hasForeignKey('locations', 'rvm_machines_location_id_foreign'));
            $this->assertFalse(MigrationGuards::hasForeignKey('locations', 'PRIMARY'));
        } finally {
            if (!Schema::hasColumn('locations', 'spot')) (require database_path('migrations/'.$file))->up();
            DB::table('locations')->where('id', $id)->delete();
            DB::table('operational_audit_logs')->where('id', $auditId)->delete();
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function recoverBins(string $file, bool $partial): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->first();
        $this->assertNotNull($original);
        $ids = [];
        foreach ([0, 1, 79, 90, 100] as $level) {
            $ids[] = DB::table('rvm_machines')->insertGetId(['machine_code' => uniqid('RECOVERY-'), 'name' => 'Retained bin',
                'aluminum_level' => $level, 'plastic_level' => $level, 'glass_level' => $level, 'paper_level' => $level]);
        }
        $snapshot = ['original_actor_id' => 123, 'operation_id' => 'fractional-recovery', 'increment' => 0.25];
        $auditId = DB::table('operational_audit_logs')->insertGetId(['principal' => 'test', 'actor_id' => null,
            'action' => 'recovery_fixture', 'details' => json_encode($snapshot), 'created_at' => now()]);
        $auditBefore = DB::table('operational_audit_logs')->where('id', $auditId)->first();
        $metadata = $this->metadata();
        try {
            DB::table('migrations')->where('migration', $name)->delete();
            if ($partial) {
                // Interrupted native ALTER: two old columns, two completed decimal columns.
                DB::statement('ALTER TABLE rvm_machines MODIFY plastic_level TINYINT UNSIGNED NOT NULL DEFAULT 0, MODIFY paper_level TINYINT UNSIGNED NOT NULL DEFAULT 0');
            }
            $this->artisan('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true])->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $this->assertEquals($metadata, $this->metadata());
            foreach ($ids as $i => $id) {
                foreach (['aluminum_level', 'plastic_level', 'glass_level', 'paper_level'] as $column) {
                    $this->assertEquals([0, 1, 79, 90, 100][$i], DB::table('rvm_machines')->where('id', $id)->value($column));
                    DB::table('rvm_machines')->where('id', $id)->update([$column => 0.25]);
                    $this->assertSame('0.25', DB::table('rvm_machines')->where('id', $id)->value($column));
                }
            }
            $this->assertEquals($auditBefore, DB::table('operational_audit_logs')->where('id', $auditId)->first());
        } finally {
            (require database_path('migrations/'.$file))->up();
            DB::table('rvm_machines')->whereIn('id', $ids)->delete();
            DB::table('operational_audit_logs')->where('id', $auditId)->delete();
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function recoverVoucherExpiry(string $file, bool $partial): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->sole();
        $user = DB::table('users')->insertGetId(['name' => 'Recovery', 'email' => uniqid('recovery').'@test.local',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 0]);
        $dated = DB::table('reward_redemptions')->insertGetId(['user_id' => $user, 'reward_name' => 'Kept',
            'points_spent' => 100, 'voucher_code' => uniqid('RVM-'), 'expires_at' => '2026-12-18 00:00:00']);
        $legacy = DB::table('reward_redemptions')->insertGetId(['user_id' => $user, 'reward_name' => 'Legacy',
            'points_spent' => 100, 'voucher_code' => uniqid('RVM-')]);
        $metadata = $this->metadata();
        try {
            DB::table('migrations')->where('migration', $name)->delete();
            // Partial: the column committed, the index did not.
            if ($partial) Schema::table('reward_redemptions', fn ($t) => $t->dropIndex('rr_user_expires_idx'));
            $this->artisan('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true])->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $this->assertEquals($metadata, $this->metadata());
            $this->assertTrue(MigrationGuards::hasIndex('reward_redemptions', 'rr_user_expires_idx'));
            $this->assertSame('2026-12-18 00:00:00', DB::table('reward_redemptions')->where('id', $dated)->value('expires_at'));
            $this->assertNull(DB::table('reward_redemptions')->where('id', $legacy)->value('expires_at'));
            DB::table('reward_redemptions')->where('id', $legacy)->update(['expires_at' => '2026-12-31 16:00:00']);
            $this->assertSame('2026-12-31 16:00:00', DB::table('reward_redemptions')->where('id', $legacy)->value('expires_at'));
        } finally {
            (require database_path('migrations/'.$file))->up();
            DB::table('reward_redemptions')->whereIn('id', [$dated, $legacy])->delete();
            DB::table('users')->where('id', $user)->delete();
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function recoverAlerts(string $file, bool $partial): void
    {
        $this->artisan('migrate', ['--force'=>true])->assertExitCode(0);
        $name=basename($file,'.php');
        $original=DB::table('migrations')->where('migration',$name)->sole();
        $machine=DB::table('rvm_machines')->insertGetId(['machine_code'=>uniqid('ALERT-RECOVERY-'),'name'=>'Recovery','location_name'=>'Lobby','plastic_level'=>90]);
        $episode=DB::table('bin_alert_episodes')->insertGetId(['machine_id'=>$machine,'material'=>'plastic','highest_band'=>90,'opened_at'=>'2026-12-03 04:00:00','acknowledged_actor_id'=>123]);
        $state=DB::table('bin_alert_states')->insertGetId(['machine_id'=>$machine,'material'=>'plastic','current_episode_id'=>$episode]);
        $delivery=DB::table('bin_alert_notifications')->insertGetId(['episode_id'=>$episode,'band'=>90,'slot'=>0,'next_attempt_at'=>'2026-12-03 04:00:00','attempts'=>3,'status'=>'sent','telegram_message_id'=>987]);
        $metadata=$this->metadata();
        $before=(array) DB::table('bin_alert_notifications')->find($delivery);
        try {
            DB::table('migrations')->where('migration',$name)->delete();
            if ($partial) {
                Schema::table('bin_alert_notifications', function ($t) { $t->dropForeign('ban_episode_fk'); $t->dropUnique('ban_delivery_uq'); $t->dropColumn('last_error'); });
                Schema::table('bin_alert_states', fn ($t) => $t->dropForeign('bas_episode_fk'));
                Schema::table('bin_alert_episodes', fn ($t) => $t->dropForeign('bae_ack_user_fk'));
            }
            $this->artisan('migrate',['--path'=>'database/migrations/'.$file,'--force'=>true])->assertExitCode(0);
            $this->assertSame(1,DB::table('migrations')->where('migration',$name)->count());
            // Recovery restores the same schema (physical column order may change after ADD).
            $after=$this->metadata();
            $columns = function ($rows) {
                $normalized=[];
                foreach ($rows as $row) {
                    $column=(array) $row;
                    unset($column['ORDINAL_POSITION']);
                    $normalized[$row->TABLE_NAME.'.'.$row->COLUMN_NAME]=$column;
                }
                ksort($normalized);
                return $normalized;
            };
            $this->assertEquals($columns($metadata[0]),$columns($after[0]));
            foreach ([1,2,3] as $i) $this->assertEquals($metadata[$i],$after[$i]);
            $this->assertEquals($before,(array) DB::table('bin_alert_notifications')->find($delivery));
            $this->assertSame(123,DB::table('bin_alert_episodes')->find($episode)->acknowledged_actor_id);
            foreach ([0,1,79,90,100,0.25] as $level) {
                DB::table('rvm_machines')->where('id',$machine)->update(['plastic_level'=>$level]);
                $this->assertEquals($level,DB::table('rvm_machines')->where('id',$machine)->value('plastic_level'));
            }
        } finally {
            (require database_path('migrations/'.$file))->up();
            DB::table('bin_alert_notifications')->where('id',$delivery)->delete();
            DB::table('bin_alert_states')->where('id',$state)->delete();
            DB::table('bin_alert_episodes')->where('id',$episode)->delete();
            DB::table('rvm_machines')->where('id',$machine)->delete();
            DB::table('migrations')->where('migration',$name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function recoverRewardCategories(string $file, bool $partial): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->sole();
        $category = DB::table('reward_categories')->insertGetId(['name' => 'Kekal', 'name_en' => 'Kept',
            'name_id' => 'Tetap', 'slug' => uniqid('recovery-'), 'created_at' => '2026-12-03 12:34:56']);
        $item = DB::table('reward_items')->insertGetId(['name' => 'Recovery reward', 'points_cost' => 5,
            'reward_category_id' => $category, 'category' => 'Legacy', 'category_id' => 'Teks Indonesia']);
        $audit = DB::table('operational_audit_logs')->insertGetId(['principal' => 'migration-recovery', 'action' => 'category_recovery',
            'created_at' => now(), 'details' => json_encode(['original_actor_id' => 321, 'before' => ['name' => 'Legacy'], 'after' => ['name' => 'Kekal']])]);
        $auditBefore = DB::table('operational_audit_logs')->find($audit);
        $categoryBefore = DB::table('reward_categories')->find($category);
        $metadata = $this->metadata();
        try {
            DB::table('migrations')->where('migration', $name)->delete();
            if ($partial) {
                Schema::table('reward_items', function ($t) { $t->dropForeign('ri_reward_category_fk'); $t->dropIndex('ri_reward_category_idx'); });
                Schema::table('reward_categories', function ($t) { $t->dropUnique('reward_categories_slug_unique'); $t->dropColumn('updated_at'); });
            }
            $this->artisan('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true])->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $this->assertEquals($metadata, $this->metadata());
            $this->assertEquals($categoryBefore, DB::table('reward_categories')->find($category));
            $this->assertEquals($auditBefore, DB::table('operational_audit_logs')->find($audit));
            $this->assertSame('Teks Indonesia', DB::table('reward_items')->where('id', $item)->value('category_id'));
            $this->assertSame($category, DB::table('reward_items')->where('id', $item)->value('reward_category_id'));
            DB::table('reward_items')->where('id', $item)->update(['reward_category_id' => null]);
            $this->assertNull(DB::table('reward_items')->where('id', $item)->value('reward_category_id'));
            DB::table('reward_items')->where('id', $item)->update(['reward_category_id' => $category]);
        } finally {
            (require database_path('migrations/'.$file))->up();
            DB::table('reward_items')->where('id', $item)->delete();
            DB::table('reward_categories')->where('id', $category)->delete();
            DB::table('operational_audit_logs')->where('id', $audit)->delete();
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function recoverPointNotices(string $file, bool $partial): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $name = basename($file, '.php');
        $original = DB::table('migrations')->where('migration', $name)->sole();
        $user = DB::table('users')->insertGetId(['name' => 'Recovery', 'email' => uniqid('point-recovery').'@test.local', 'role' => 'admin']);
        $operation = DB::table('point_adjustment_operations')->insertGetId(['request_key' => (string) \Illuminate\Support\Str::uuid(),
            'payload_hash' => str_repeat('a', 64), 'operation_type' => 'adjust', 'actor_id' => $user, 'user_id' => $user,
            'original_actor_id' => $user, 'original_user_id' => $user, 'currency' => 'demo', 'direction' => 'add',
            'amount' => '9007199254740991', 'reason_code' => 'event_bonus', 'ledger_table' => 'demo_points_history', 'ledger_id' => 123,
            'response_json' => '{"success":true,"demo_total_points":"9007199254740993"}']);
        $notice = DB::table('point_notices')->insertGetId(['user_id' => $user, 'original_user_id' => $user, 'currency' => 'demo',
            'ledger_table' => 'demo_points_history', 'ledger_id' => 123, 'direction' => 'add', 'points' => '9007199254740991',
            'balance_after' => '9007199254740993', 'reason_text' => 'Keep reason']);
        $beforeOperation = DB::table('point_adjustment_operations')->find($operation);
        $beforeNotice = DB::table('point_notices')->find($notice);
        $metadata = $this->metadata();
        try {
            DB::table('migrations')->where('migration', $name)->delete();
            if ($partial) {
                Schema::table('point_adjustment_operations', function ($t) {
                    $t->dropForeign('pao_actor_fk'); $t->dropForeign('pao_user_fk'); $t->dropUnique('pao_request_key_uq'); $t->dropColumn('internal_note');
                });
                Schema::table('point_notices', function ($t) {
                    $t->dropForeign('pn_user_fk'); $t->dropUnique('pn_ledger_uq'); $t->dropIndex('pn_unseen_idx'); $t->dropColumn('seen_at');
                });
                Schema::table('points_history', fn ($t) => $t->dropForeign('ph_user_retained_fk'));
            }
            $this->artisan('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true])->assertExitCode(0);
            $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            $normalize = function ($rows) {
                $result = [];
                foreach ($rows as $row) { $row = (array) $row; unset($row['ORDINAL_POSITION']); $result[$row['TABLE_NAME'].'.'.$row['COLUMN_NAME']] = $row; }
                ksort($result); return $result;
            };
            $after = $this->metadata();
            $this->assertEquals($normalize($metadata[0]), $normalize($after[0]));
            foreach ([1, 2, 3] as $i) $this->assertEquals($metadata[$i], $after[$i]);
            $this->assertEquals($beforeOperation, DB::table('point_adjustment_operations')->find($operation));
            $this->assertEquals($beforeNotice, DB::table('point_notices')->find($notice));
            DB::table('users')->where('id', $user)->delete();
            $this->assertNull(DB::table('point_notices')->find($notice)->user_id);
            $this->assertNull(DB::table('point_adjustment_operations')->find($operation)->actor_id);
            $this->assertSame($user, DB::table('point_adjustment_operations')->find($operation)->original_actor_id);
        } finally {
            (require database_path('migrations/'.$file))->up();
            DB::table('point_notices')->where('id', $notice)->delete();
            DB::table('point_adjustment_operations')->where('id', $operation)->delete();
            DB::table('users')->where('id', $user)->delete();
            DB::table('migrations')->where('migration', $name)->delete();
            DB::table('migrations')->insert((array) $original);
        }
    }

    private function metadata(): array
    {
        return [
            DB::select('SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'),
            DB::select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, COLLATION, SUB_PART, INDEX_TYPE FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'),
            DB::select('SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION'),
            DB::select('SELECT TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, UPDATE_RULE, DELETE_RULE FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME'),
        ];
    }
}
