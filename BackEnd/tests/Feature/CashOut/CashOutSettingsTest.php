<?php

namespace Tests\Feature\CashOut;

use App\Models\AdminLog;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\CashOut\CashOutSettings;
use App\Services\CashRedeemSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashOutSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringStartsWith('rvm_db_test', \DB::connection()->getDatabaseName());
        $this->removeLegacyFile();
    }

    protected function tearDown(): void
    {
        $this->removeLegacyFile();
        parent::tearDown();
    }

    private function removeLegacyFile(): void
    {
        $path = app(CashRedeemSettingsService::class)->path();
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'Cash-out Admin', 'email' => 'cash-out-settings@test.local',
            'role' => 'admin', 'is_verified' => 1, 'total_points' => 0,
        ]);
        Sanctum::actingAs($admin, ['*']);

        return $admin;
    }

    private function values(array $overrides = []): array
    {
        return array_merge([
            'points_per_unit' => 100, 'rm_per_unit' => 1.00, 'min_points' => 500,
            'daily_max_sen' => 5000, 'payout_method' => 'manual',
        ], $overrides);
    }

    public function test_defaults_when_no_row(): void
    {
        $this->assertSame([
            'points_per_unit' => 100, 'rm_per_unit' => 0.10, 'min_points' => 500,
            'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => false, 'version' => 1,
        ], app(CashOutSettings::class)->get());
        $this->assertTrue(app(CashOutSettings::class)->isOpen());
    }

    public function test_save_increments_version_and_confirms(): void
    {
        $admin = $this->admin();
        $this->getJson('/api/admin/cash-out-settings')->assertOk()->assertJsonPath('settings.version', 1);
        $this->putJson('/api/admin/cash-out-settings', $this->values())
            ->assertOk()->assertJsonPath('settings.version', 2)->assertJsonPath('settings.confirmed', true);
        $this->putJson('/api/admin/cash-out-settings', $this->values(['daily_max_sen' => 6000]))
            ->assertOk()->assertJsonPath('settings.version', 3);

        $this->getJson('/api/admin/cash-out-settings')->assertOk()
            ->assertJsonPath('settings.daily_max_sen', 6000)->assertJsonPath('settings.version', 3);
        $row = AppSetting::findOrFail('cash_out');
        $this->assertSame(3, $row->version);
        $this->assertTrue($row->value['confirmed']);
        $this->assertSame(2, AdminLog::where('admin_id', $admin->id)->where('action', 'cash_out_settings_updated')->count());
        $this->assertFileDoesNotExist(app(CashRedeemSettingsService::class)->path());
    }

    public static function invalidValues(): array
    {
        return [
            'zero conversion points' => ['points_per_unit', 0],
            'zero rate' => ['rm_per_unit', 0],
            'negative rate' => ['rm_per_unit', -0.01],
            'rate below one sen' => ['rm_per_unit', 0.001],
            'daily cap below RM 1' => ['daily_max_sen', 99],
            'zero minimum points' => ['min_points', 0],
            'gateway outside this plan' => ['payout_method', 'billplz'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_save_rejects_invalid_values(string $field, mixed $value): void
    {
        $this->admin();
        $this->putJson('/api/admin/cash-out-settings', $this->values([$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('app_settings', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_service_validates_even_without_controller(): void
    {
        $admin = $this->admin();
        $this->expectException(ValidationException::class);
        app(CashOutSettings::class)->save($this->values(['points_per_unit' => 0]), $admin);
    }

    public function test_closed_in_production_until_confirmed(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $settings = app(CashOutSettings::class);
        $this->assertFalse($settings->isOpen());
        $settings->save($this->values(), $this->admin());
        $this->assertTrue($settings->isOpen());
        $this->assertTrue($settings->get()['confirmed']);
    }

    public function test_file_not_imported_in_production(): void
    {
        file_put_contents(app(CashRedeemSettingsService::class)->path(), json_encode($this->values()));
        $this->app->detectEnvironment(fn () => 'production');
        $settings = app(CashOutSettings::class);
        $this->assertSame(0.10, $settings->get()['rm_per_unit']);
        $this->assertFalse($settings->isOpen());
        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_stored_legacy_rate_seeds_a_closed_draft(): void
    {
        // codex/admin-machines-redesign keeps the old rate under cash_redeem_settings.
        AppSetting::create(['key' => 'cash_redeem_settings', 'value' => ['points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000]]);
        $this->app->detectEnvironment(fn () => 'production');
        $settings = app(CashOutSettings::class);
        $this->assertSame([
            'points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000,
            'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => false, 'version' => 1,
        ], $settings->get());
        $this->assertFalse($settings->isOpen());
        $this->assertDatabaseMissing('app_settings', ['key' => 'cash_out']);
    }

    public function test_imported_legacy_snapshot_prefills_a_closed_draft(): void
    {
        $path = storage_path('app/cash-out-handoff-test.json');
        file_put_contents($path, json_encode(['version' => 1, 'settings' => [
            'cash_redeem_settings' => ['points_per_unit' => 300, 'rm_per_unit' => 0.5, 'min_points' => 1200],
        ]]));
        try {
            $this->artisan('settings:import-legacy', ['path' => $path])->assertSuccessful();
        } finally {
            @unlink($path);
        }
        $this->app->detectEnvironment(fn () => 'production');
        $settings = app(CashOutSettings::class)->get();
        $this->assertSame([300, 0.5, 1200, false], [$settings['points_per_unit'], $settings['rm_per_unit'], $settings['min_points'], $settings['confirmed']]);
        $this->assertFalse(app(CashOutSettings::class)->isOpen());
    }

    public function test_invalid_stored_legacy_rate_is_ignored(): void
    {
        AppSetting::create(['key' => 'cash_redeem_settings', 'value' => ['points_per_unit' => 0, 'rm_per_unit' => 0.25, 'min_points' => 1000]]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(100, app(CashOutSettings::class)->get()['points_per_unit']);
    }

    public function test_legacy_file_imported_once_outside_production(): void
    {
        $path = app(CashRedeemSettingsService::class)->path();
        file_put_contents($path, json_encode(['points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000]));
        $settings = app(CashOutSettings::class);
        $this->assertSame([
            'points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000,
            'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => false, 'version' => 1,
        ], $settings->get());
        $this->assertDatabaseHas('app_settings', ['key' => 'cash_out', 'version' => 1]);
        file_put_contents($path, json_encode($this->values(['points_per_unit' => 400])));
        $this->assertSame(200, app(CashOutSettings::class)->get()['points_per_unit']);
        unlink($path);
        $this->assertSame(0.25, $settings->get()['rm_per_unit']);
        $this->assertDatabaseCount('app_settings', 1);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse($settings->isOpen());
    }

    public function test_legacy_alias_and_wrapper_share_database_settings(): void
    {
        $admin = $this->admin();
        $this->putJson('/api/admin/cash-redeem-settings', $this->values(['points_per_unit' => 200]))
            ->assertOk()->assertJsonPath('settings.version', 2);
        $this->getJson('/api/admin/cash-out-settings')->assertOk()->assertJsonPath('settings.points_per_unit', 200);
        $this->assertSame(200, app(CashRedeemSettingsService::class)->load()['points_per_unit']);
        $this->assertDatabaseHas('admin_logs', ['admin_id' => $admin->id, 'action' => 'cash_out_settings_updated']);

        $this->putJson('/api/admin/cash-out-settings', $this->values(['daily_max_sen' => 8000]))->assertOk();
        $this->getJson('/api/admin/cash-redeem-settings')->assertOk()->assertJsonPath('settings.daily_max_sen', 8000);
    }

    public function test_actorless_legacy_wrapper_save_does_not_confirm_production_rate(): void
    {
        app(CashRedeemSettingsService::class)->save([
            'points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000,
        ]);
        $this->assertDatabaseHas('app_settings', ['key' => 'cash_out']);
        $this->assertSame(200, app(CashOutSettings::class)->get()['points_per_unit']);
        $this->assertFalse(app(CashOutSettings::class)->get()['confirmed']);
        $this->assertFileDoesNotExist(app(CashRedeemSettingsService::class)->path());
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(app(CashOutSettings::class)->isOpen());
    }

    public function test_sens_per_points_is_integer_math(): void
    {
        $settings = app(CashOutSettings::class);
        $settings->save($this->values(), $this->admin());
        $this->assertSame(1200, $settings->sensPerPoints(1250));
        $this->assertSame(0, $settings->sensPerPoints(99));
        $settings->save($this->values(['rm_per_unit' => 0.29]), User::first());
        $this->assertSame(348, $settings->sensPerPoints(1250));
        $settings->save($this->values(['rm_per_unit' => 0.025]), User::first());
        $this->assertSame(36, $settings->sensPerPoints(1250));
    }

    public function test_non_admin_cannot_read_or_update_settings(): void
    {
        $user = User::create(['name' => 'Recycler', 'email' => 'settings-user@test.local', 'role' => 'user', 'is_verified' => 1]);
        Sanctum::actingAs($user, ['*']);
        $this->getJson('/api/admin/cash-out-settings')->assertForbidden();
        $this->putJson('/api/admin/cash-out-settings', $this->values())->assertForbidden();
        $this->assertDatabaseCount('app_settings', 0);
    }
    // X77: the authenticated model can be stale; a demotion or suspension committed while the save waited
    // for the admin's user lock must stop the save (both the canonical and the legacy alias route).
    public static function revokedAccess(): array
    {
        return [
            'demoted, cash-out route' => [['role' => 'user'], '/api/admin/cash-out-settings'],
            'suspended, cash-out route' => [['account_status' => 'suspended'], '/api/admin/cash-out-settings'],
            'demoted, legacy route' => [['role' => 'user'], '/api/admin/cash-redeem-settings'],
            'suspended, legacy route' => [['account_status' => 'suspended'], '/api/admin/cash-redeem-settings'],
        ];
    }

    #[DataProvider('revokedAccess')]
    public function test_settings_save_rechecks_admin_from_locked_row(array $change, string $url): void
    {
        $admin = $this->admin(); // Sanctum keeps this in-memory model: still admin/active
        User::whereKey($admin->id)->update($change);
        $this->putJson($url, $this->values())->assertForbidden();
        $this->assertDatabaseCount('app_settings', 0);
        $this->assertDatabaseCount('admin_logs', 0);
    }
}
