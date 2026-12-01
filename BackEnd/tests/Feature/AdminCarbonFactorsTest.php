<?php

namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\AppSetting;
use App\Models\RvmMachine;
use App\Models\User;
use App\Services\CarbonFactorService;
use App\Services\CarbonService;
use App\Services\PlatformCreditService;
use App\Services\PlatformSettingsService;
use App\Services\SettingsStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCarbonFactorsTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULTS = ['aluminum' => 0.226, 'plastic' => 0.012, 'paper' => 0.01, 'glass' => 0.15, 'food_waste' => 0.44];

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::query()->delete();
        Storage::fake('local');
        config(['platform.enabled' => true]);
    }

    private function authenticate(string $role = 'admin'): User
    {
        $user = User::create(['name' => 'Carbon admin', 'email' => 'carbon@test.local', 'role' => $role, 'is_verified' => true, 'total_points' => 0]);
        Sanctum::actingAs($user);
        return $user;
    }

    public function test_defaults_match_published_sources(): void
    {
        $this->assertSame(self::DEFAULTS, app(CarbonFactorService::class)->load());
    }

    public function test_admin_updates_factors_and_totals_follow(): void
    {
        $this->authenticate();
        $this->assertSame(0.226, CarbonService::forMaterial('aluminum'));
        $before = CarbonService::sources();
        $factors = array_replace(self::DEFAULTS, ['aluminum' => 0.25]);
        $this->putJson('/api/admin/carbon-factors', $factors)->assertOk()->assertJsonPath('factors.aluminum', 0.25);
        $this->assertSame(0.25, CarbonService::forMaterial('aluminum'));
        $this->assertSame(0.5, CarbonService::forCounts(['aluminum' => 2]));
        $this->getJson('/api/carbon/sources')->assertOk()->assertJsonPath('sources.aluminum.kg_co2e_per_item', 0.25);
        foreach ($before as $material => $source) {
            foreach (['mass_g', 'reference', 'derived'] as $key) {
                $this->assertSame($source[$key], CarbonService::sources()[$material][$key]);
            }
        }
    }

    public function test_update_is_audited_with_old_and_new_value_and_unchanged_is_ignored(): void
    {
        $this->authenticate();
        $factors = array_replace(self::DEFAULTS, ['aluminum' => 0.25]);
        $this->putJson('/api/admin/carbon-factors', $factors)->assertOk();
        $details = json_decode(AdminLog::where('action', 'update_carbon_factors')->sole()->details, true);
        $this->assertEquals(0.226, $details['params']['old']['aluminum']);
        $this->assertEquals(0.25, $details['params']['new']['aluminum']);
        $this->putJson('/api/admin/carbon-factors', array_map('strval', $factors))->assertOk();
        $this->assertDatabaseCount('admin_logs', 1);
    }

    public function test_legacy_custom_composter_carbon_survives_initialization(): void
    {
        Storage::disk('local')->put('platform_settings.json', json_encode(['composter_points_per_kg' => 12, 'composter_kg_co2_per_kg' => 0.7]));
        $this->assertSame(0.7, app(CarbonFactorService::class)->load()['food_waste']);
        $this->assertSame(0.7, app(PlatformSettingsService::class)->load()['composter_kg_co2_per_kg']);
        app(CarbonFactorService::class)->save(array_replace(self::DEFAULTS, ['food_waste' => 0.8]));
        app(SettingsStore::class)->put('platform_settings', ['composter_points_per_kg' => 20, 'composter_kg_co2_per_kg' => 0.9]);
        $this->assertSame(0.8, app(PlatformSettingsService::class)->load()['composter_kg_co2_per_kg']);
    }

    public function test_composter_factor_is_shared_and_points_only_save_preserves_it(): void
    {
        $this->authenticate();
        $this->putJson('/api/admin/carbon-factors', array_replace(self::DEFAULTS, ['food_waste' => 0.5]))->assertOk();
        $this->assertSame(0.5, app(PlatformSettingsService::class)->load()['composter_kg_co2_per_kg']);
        $this->putJson('/api/admin/platform/settings', ['composter_points_per_kg' => 15])->assertOk()
            ->assertJsonPath('settings.composter_kg_co2_per_kg', 0.5);
        $this->putJson('/api/admin/platform/settings', ['composter_points_per_kg' => 15, 'composter_kg_co2_per_kg' => 0.6])->assertOk();
        $this->getJson('/api/admin/carbon-factors')->assertJsonPath('factors.food_waste', 0.6);
        $details = json_decode(AdminLog::where('action', 'update_platform_settings')->latest('id')->first()->details, true);
        $this->assertEquals(0.5, $details['params']['old']['composter_kg_co2_per_kg']);
        $this->assertEquals(0.6, $details['params']['new']['composter_kg_co2_per_kg']);
    }

    public function test_carbon_routes_work_when_platform_mode_is_disabled(): void
    {
        $this->authenticate();
        config(['platform.enabled' => false]);
        $this->getJson('/api/admin/carbon-factors')->assertOk()->assertJsonPath('factors.food_waste', 0.44);
        $this->putJson('/api/admin/carbon-factors', array_replace(self::DEFAULTS, ['plastic' => 0]))->assertOk();
    }

    public function test_non_admin_cannot_update(): void
    {
        $this->authenticate('user');
        $this->getJson('/api/admin/carbon-factors')->assertForbidden();
        $this->putJson('/api/admin/carbon-factors', self::DEFAULTS)->assertForbidden();
    }

    public function test_rejects_out_of_range_and_missing_factors(): void
    {
        $this->authenticate();
        foreach ([['aluminum' => 6], ['plastic' => -0.1], ['food_waste' => 0], ['paper' => null], ['glass' => 'invalid']] as $override) {
            $this->putJson('/api/admin/carbon-factors', array_replace(self::DEFAULTS, $override))->assertUnprocessable();
        }
        $this->putJson('/api/admin/carbon-factors', ['aluminum' => 0.25])->assertUnprocessable();
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_existing_history_is_unchanged_and_new_activity_uses_current_factors(): void
    {
        $admin = $this->authenticate();
        $user = User::forceCreate(['name' => 'Carbon demo', 'email' => 'carbon-demo@test.local',
            'role' => 'user', 'account_role' => 'demo', 'is_verified' => true, 'total_points' => 0]);
        \App\Support\DemoRoleFlag::set(['enabled' => true, 'ticks_enabled' => true], null, 'test');
        $compactor = RvmMachine::create(['machine_code' => 'FACTOR-C', 'name' => 'Compactor', 'machine_type' => 'compactor', 'status' => 'active', 'is_demo' => true]);
        $composter = RvmMachine::create(['machine_code' => 'FACTOR-F', 'name' => 'Composter', 'machine_type' => 'composter', 'status' => 'active', 'is_demo' => true]);
        $credit = app(PlatformCreditService::class);
        $slot = now()->startOfMinute();
        $oldBatch = $credit->creditCompactorBatch($user, $compactor, 0, 2, 0, $slot);
        $oldDeposit = $credit->creditComposterDeposit($user, $composter, 2, $slot);
        $this->assertNotNull($oldBatch, 'Carbon regression must create a permitted simulated batch');
        $this->assertNotNull($oldDeposit, 'Carbon regression must create a permitted simulated deposit');
        $this->putJson('/api/admin/carbon-factors', array_replace(self::DEFAULTS, ['aluminum' => 0.25, 'food_waste' => 0.5]))->assertOk();
        $this->assertSame('0.452', $oldBatch->fresh()->carbon_kg);
        $this->assertSame('0.880', $oldDeposit->fresh()->carbon_kg);
        $this->assertSame('0.500', $credit->creditCompactorBatch($user, $compactor, 0, 2, 0, $slot->copy()->addMinute())->carbon_kg);
        $this->assertSame('1.000', $credit->creditComposterDeposit($user, $composter, 2, $slot->copy()->addMinute())->carbon_kg);
        $this->assertSame(0, (int) $admin->fresh()->total_points);
        $this->assertSame(0, (int) $user->fresh()->total_points);
        $this->assertSame(4, \App\Models\DemoPointsHistory::where('user_id', $user->id)->count());
    }

    public static function settingsEndpoints(): array
    {
        return [
            'reward' => ['/api/admin/reward-config', 'reward_config', ['plastic' => 5, 'aluminum' => 8, 'glass' => 5, 'paper' => 3], ['plastic' => 7, 'aluminum' => 8, 'glass' => 5, 'paper' => 3]],
            'compactor' => ['/api/admin/compactor-settings', 'compactor_settings', ['plastic' => 3, 'aluminum' => 3, 'points_plastic' => 5, 'points_aluminum' => 8], ['plastic' => 4, 'aluminum' => 3]],
            'platform' => ['/api/admin/platform/settings', 'platform_settings', ['composter_points_per_kg' => 10, 'composter_kg_co2_per_kg' => 0.44], ['composter_points_per_kg' => 12, 'composter_kg_co2_per_kg' => 0.5]],
            // cash-redeem-settings is an alias of cash-out settings: every save confirms the rate,
            // bumps its version and is logged, so it is covered by CashOutSettingsTest instead.
            'carbon' => ['/api/admin/carbon-factors', 'carbon_factors', self::DEFAULTS, array_replace(self::DEFAULTS, ['aluminum' => 0.25, 'food_waste' => 0.5])],
        ];
    }

    public function test_full_reward_update_upgrades_partial_and_empty_configurations(): void
    {
        $this->authenticate();
        $full = ['plastic' => 6, 'aluminum' => 9, 'glass' => 5, 'paper' => 0];
        foreach ([['plastic' => 6, 'aluminum' => 9], []] as $old) {
            app(SettingsStore::class)->put('reward_config', $old);
            $response = $this->putJson('/api/admin/reward-config', $full)->assertOk();
            $details = json_decode(AdminLog::where('action', 'update_reward_config')->latest('id')->firstOrFail()->details, true);
            foreach ([[$full, $response->json('config')], [$old, $details['params']['old']],
                [$full, $details['params']['new']], [$full, app(SettingsStore::class)->get('reward_config')]] as [$expected, $actual]) {
                // MySQL reorders JSON object keys; scalar types and values remain strict.
                ksort($expected);
                ksort($actual);
                $this->assertSame($expected, $actual);
            }
            $this->assertStringContainsString('glass: unset → 5', $details['params']['changes']);
            $this->assertStringContainsString('paper: unset → 0', $details['params']['changes']);
        }
        $this->assertDatabaseCount('admin_logs', 2);
    }

    public function test_valid_zero_replaces_legacy_null_and_false_reward_values(): void
    {
        $this->authenticate();
        $full = ['plastic' => 0, 'aluminum' => 9, 'glass' => 5, 'paper' => 3];
        foreach ([null, false] as $legacy) {
            app(SettingsStore::class)->put('reward_config', array_replace($full, ['plastic' => $legacy]));
            $this->putJson('/api/admin/reward-config', $full)->assertOk()->assertJsonPath('config.plastic', 0);
            $this->assertSame(0, app(SettingsStore::class)->get('reward_config')['plastic']);
            $details = json_decode(AdminLog::where('action', 'update_reward_config')->latest('id')->firstOrFail()->details, true);
            $this->assertSame($legacy, $details['params']['old']['plastic']);
            $this->assertSame(0, $details['params']['new']['plastic']);
            $this->assertStringContainsString('plastic: ' . json_encode($legacy) . ' → 0', $details['params']['changes']);
        }
        $this->assertDatabaseCount('admin_logs', 2);
    }

    /** @dataProvider settingsEndpoints */
    public function test_setting_changes_roll_back_when_audit_fails(string $url, string $key, array $old, array $new): void
    {
        $this->authenticate();
        app(SettingsStore::class)->put($key, $old);
        $this->getJson($url)->assertOk();
        $beforeFactors = app(CarbonFactorService::class)->load();
        $this->withoutExceptionHandling();
        AdminLog::creating(function () { throw new \RuntimeException('Forced audit failure'); });
        try {
            $this->putJson($url, $new);
            $this->fail('The audit failure must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Forced audit failure', $error->getMessage());
        } finally {
            AdminLog::flushEventListeners();
        }
        $this->assertEquals($old, app(SettingsStore::class)->get($key));
        $this->assertEquals($beforeFactors, app(CarbonFactorService::class)->load());
        $this->assertDatabaseCount('admin_logs', 0);
    }

    /** @dataProvider settingsEndpoints */
    public function test_unchanged_updates_do_not_create_logs(string $url, string $key, array $old, array $new): void
    {
        $this->authenticate();
        app(SettingsStore::class)->put($key, $old);
        $this->putJson($url, array_map('strval', $old))->assertOk();
        $this->assertDatabaseCount('admin_logs', 0);
    }
}
