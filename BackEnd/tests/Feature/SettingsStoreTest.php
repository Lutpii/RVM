<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\CashRedeemSettingsService;
use App\Services\CompactorSettingsService;
use App\Services\PlatformSettingsService;
use App\Services\RewardConfigService;
use App\Services\SettingsStore;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Some existing read-only endpoint tests initialize defaults outside a
        // transaction. These import fixtures specifically require an empty store.
        AppSetting::query()->delete();
        Storage::fake('local');
        foreach (['config_filename', 'compactor_settings_filename', 'cash_redeem_settings_filename'] as $key) {
            config(["rewards.$key" => 'settings-store-test-' . $key . '.json']);
        }
        $this->cleanLegacyFiles();
    }

    protected function tearDown(): void
    {
        $this->cleanLegacyFiles();
        parent::tearDown();
    }

    private function cleanLegacyFiles(): void
    {
        foreach ([RewardConfigService::class, CompactorSettingsService::class, CashRedeemSettingsService::class] as $service) {
            @unlink(app($service)->path());
        }
    }

    private function assertSettingsSame(array $expected, array $actual): void
    {
        // MySQL normalizes JSON object-key order; scalar values/types still matter.
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_put_then_get_returns_the_value(): void
    {
        $store = app(SettingsStore::class);
        $store->put('reward_config', ['plastic' => 6]);
        $this->assertSame(['plastic' => 6], $store->get('reward_config'));
        $store->put('reward_config', ['plastic' => 7]);
        $this->assertSame(['plastic' => 7], $store->get('reward_config'));
        $this->assertDatabaseCount('app_settings', 1);
    }

    public function test_get_returns_default_when_missing(): void
    {
        $store = app(SettingsStore::class);
        $this->assertNull($store->get('reward_config'));
        $this->assertSame(['plastic' => 5], $store->get('reward_config', ['plastic' => 5]));
        $store->put('carbon_factors', ['plastic' => 1.2]);
        $this->assertSame(['plastic' => 1.2], $store->get('carbon_factors'));
    }

    public static function services(): array
    {
        return [
            'reward' => [RewardConfigService::class, 'reward_config', ['plastic' => 7, 'aluminum' => 8, 'glass' => 5, 'paper' => 3], ['plastic' => 9, 'aluminum' => 8, 'glass' => 5, 'paper' => 3]],
            'compactor' => [CompactorSettingsService::class, 'compactor_settings', ['plastic' => 4, 'aluminum' => 3, 'points_plastic' => 2, 'points_aluminum' => 11], ['plastic' => 6, 'aluminum' => 5, 'points_plastic' => 7, 'points_aluminum' => 9]],
            'platform' => [PlatformSettingsService::class, 'platform_settings', ['composter_points_per_kg' => 12, 'composter_kg_co2_per_kg' => 0.5], ['composter_points_per_kg' => 15, 'composter_kg_co2_per_kg' => 0.6]],
            'cash' => [CashRedeemSettingsService::class, 'cash_redeem_settings', ['points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000], ['points_per_unit' => 300, 'rm_per_unit' => 0.5, 'min_points' => 1200]],
        ];
    }

    private function legacyPath(string $service): string
    {
        return $service === PlatformSettingsService::class
            ? Storage::disk('local')->path('platform_settings.json')
            : app($service)->path();
    }

    /** @dataProvider services */
    public function test_settings_survive_without_the_json_file(string $service, string $key, array $saved, array $legacy): void
    {
        app($service)->save($saved);
        @unlink($this->legacyPath($service));
        $this->assertSettingsSame($saved, app($service)->load());
        $this->assertSettingsSame($saved, AppSetting::findOrFail($key)->value);
    }

    /** @dataProvider services */
    public function test_existing_json_file_is_imported_once(string $service, string $key, array $saved, array $legacy): void
    {
        file_put_contents($this->legacyPath($service), json_encode($legacy));
        $this->assertSettingsSame($legacy, app($service)->load());
        $this->assertNotNull(AppSetting::find($key));
        file_put_contents($this->legacyPath($service), json_encode($saved));
        $this->assertSettingsSame($legacy, app($service)->load());
    }

    /** @dataProvider services */
    public function test_existing_database_settings_always_win(string $service, string $key, array $saved, array $legacy): void
    {
        app($service)->save($saved);
        file_put_contents($this->legacyPath($service), json_encode($legacy));
        $this->assertSettingsSame($saved, app($service)->load());
    }

    /** @dataProvider services */
    public function test_concurrent_initialization_returns_the_database_winner(string $service, string $key, array $saved, array $legacy): void
    {
        file_put_contents($this->legacyPath($service), json_encode($legacy));
        $inserted = false;
        DB::listen(function (QueryExecuted $query) use ($key, $saved, &$inserted) {
            if (!$inserted && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'app_settings')) {
                $inserted = true;
                // Another initializer commits between our read and insert.
                app(SettingsStore::class)->put($key, $saved);
            }
        });
        $this->assertSettingsSame($saved, app($service)->load());
        $this->assertSettingsSame($saved, AppSetting::findOrFail($key)->value);
    }

    public function test_defaults_are_initialized_safely_without_legacy_files(): void
    {
        foreach (self::services() as [$service, $key]) {
            $defaults = app($service)->load();
            $this->assertSettingsSame($defaults, AppSetting::findOrFail($key)->value);
        }
    }

    public function test_existing_value_is_not_replaced_by_initialize(): void
    {
        $store = app(SettingsStore::class);
        $this->assertSame(['plastic' => 6], $store->initialize('reward_config', ['plastic' => 6]));
        $this->assertSame(['plastic' => 6], $store->initialize('reward_config', ['plastic' => 9]));
    }

    public function test_legacy_export_import_round_trips_and_initializes_only_missing_records(): void
    {
        $expected = [];
        foreach (self::services() as [$service, $key, $saved, $legacy]) {
            file_put_contents($this->legacyPath($service), json_encode($legacy));
            app($service)->save($saved);
            $expected[$key] = $legacy;
        }
        $path = Storage::disk('local')->path('handoff.json');
        $this->artisan('settings:export-legacy', ['path' => $path])->assertSuccessful();
        if (PHP_OS_FAMILY !== 'Windows') { // Windows has no POSIX permission bits.
            $this->assertSame(0600, fileperms($path) & 0777);
        }
        $snapshot = json_decode(file_get_contents($path), true);
        $this->assertSame(['version' => 1, 'settings' => $expected], $snapshot);
        $this->assertStringNotContainsString((string) config('app.key'), file_get_contents($path));
        $this->assertStringNotContainsString('password', file_get_contents($path));

        AppSetting::query()->where('key', '!=', 'reward_config')->delete();
        $this->artisan('settings:import-legacy', ['path' => $path])->assertSuccessful();
        foreach (self::services() as [$service, $key, $saved, $legacy]) {
            $this->assertSettingsSame($key === 'reward_config' ? $saved : $legacy, app($service)->load());
        }
        $this->artisan('settings:import-legacy', ['path' => $path])->assertSuccessful();
        // Platform loads also initialize the shared carbon factor record.
        $this->assertDatabaseCount('app_settings', 5);
    }

    public function test_export_reads_files_without_querying_the_settings_table(): void
    {
        file_put_contents(app(RewardConfigService::class)->path(), json_encode(self::services()['reward'][2]));
        Schema::rename('app_settings', 'app_settings_export_test');
        try {
            $path = Storage::disk('local')->path('handoff.json');
            $this->artisan('settings:export-legacy', ['path' => $path])->assertSuccessful();
            $this->assertSame(['reward_config' => self::services()['reward'][2]], json_decode(file_get_contents($path), true)['settings']);
        } finally {
            Schema::rename('app_settings_export_test', 'app_settings');
        }
    }

    public function test_export_without_legacy_files_does_not_initialize_database_defaults(): void
    {
        $path = Storage::disk('local')->path('empty-handoff.json');
        $this->artisan('settings:export-legacy', ['path' => $path])->assertSuccessful();
        $this->assertSame(['version' => 1, 'settings' => []], json_decode(file_get_contents($path), true));
        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_import_rejects_invalid_snapshots_before_writing_any_records(): void
    {
        $valid = ['reward_config' => self::services()['reward'][2]];
        foreach ([
            '{invalid',
            json_encode(['version' => 2, 'settings' => $valid]),
            json_encode(['version' => 1, 'settings' => $valid, 'password' => 'secret']),
            json_encode(['version' => 1, 'settings' => $valid + ['credentials' => ['password' => 'secret']]]),
            json_encode(['version' => 1, 'settings' => $valid + ['compactor_settings' => ['plastic' => 99, 'aluminum' => 3]]]),
            json_encode(['version' => 1, 'settings' => ['platform_settings' => ['composter_points_per_kg' => 12]]]),
            json_encode(['version' => 1, 'settings' => ['cash_redeem_settings' => ['points_per_unit' => 0, 'rm_per_unit' => 0.1, 'min_points' => 500]]]),
        ] as $contents) {
            $path = Storage::disk('local')->path('invalid.json');
            file_put_contents($path, $contents);
            $this->artisan('settings:import-legacy', ['path' => $path])->assertFailed();
            $this->assertDatabaseCount('app_settings', 0);
        }
    }

    public function test_import_normalizes_validated_numeric_strings_before_services_read_them(): void
    {
        $path = Storage::disk('local')->path('numeric-strings.json');
        file_put_contents($path, json_encode(['version' => 1, 'settings' => [
            'compactor_settings' => ['plastic' => '6', 'aluminum' => '7', 'points_plastic' => '0', 'points_aluminum' => '11'],
            'platform_settings' => ['composter_points_per_kg' => '12', 'composter_kg_co2_per_kg' => '0.5'],
        ]]));
        $this->artisan('settings:import-legacy', ['path' => $path])->assertSuccessful();
        $this->assertSettingsSame(['plastic' => 6, 'aluminum' => 7, 'points_plastic' => 0, 'points_aluminum' => 11], app(CompactorSettingsService::class)->load());
        $this->assertSettingsSame(['composter_points_per_kg' => 12, 'composter_kg_co2_per_kg' => 0.5], app(PlatformSettingsService::class)->load());
        $this->assertSame(12, app(SettingsStore::class)->get('platform_settings')['composter_points_per_kg']);
    }

    public function test_import_capacity_only_numeric_strings_preserves_validated_capacities(): void
    {
        $path = Storage::disk('local')->path('old-capacity-strings.json');
        file_put_contents($path, json_encode(['version' => 1, 'settings' => [
            'compactor_settings' => ['plastic' => '6', 'aluminum' => '7'],
        ]]));
        $this->artisan('settings:import-legacy', ['path' => $path])->assertSuccessful();
        $settings = app(CompactorSettingsService::class)->load();
        $this->assertSame(6, $settings['plastic']);
        $this->assertSame(7, $settings['aluminum']);
    }

    public function test_export_rejects_invalid_legacy_data_without_overwriting_snapshot(): void
    {
        file_put_contents(app(RewardConfigService::class)->path(), '{"password":"secret"}');
        $path = Storage::disk('local')->path('handoff.json');
        file_put_contents($path, 'existing snapshot');
        $this->artisan('settings:export-legacy', ['path' => $path])->assertFailed();
        $this->assertSame('existing snapshot', file_get_contents($path));
    }

    public function test_missing_snapshot_is_reported_as_failure(): void
    {
        $this->artisan('settings:import-legacy', ['path' => Storage::disk('local')->path('missing.json')])->assertFailed();
        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_invalid_individual_values_keep_existing_service_fallbacks(): void
    {
        file_put_contents($this->legacyPath(CompactorSettingsService::class), '{"plastic":99,"aluminum":4}');
        file_put_contents($this->legacyPath(PlatformSettingsService::class), '{"composter_points_per_kg":0,"composter_kg_co2_per_kg":0.5}');
        $this->assertSame(3, app(CompactorSettingsService::class)->load()['plastic']);
        $this->assertSame(4, app(CompactorSettingsService::class)->load()['aluminum']);
        $this->assertSame(['composter_points_per_kg' => 10, 'composter_kg_co2_per_kg' => 0.5], app(PlatformSettingsService::class)->load());
    }
}
