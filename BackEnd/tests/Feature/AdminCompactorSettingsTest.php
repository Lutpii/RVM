<?php
// BackEnd/tests/Feature/AdminCompactorSettingsTest.php
namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\User;
use App\Services\AiService;
use App\Services\CompactorSettingsService;
use App\Services\RewardConfigService;
use App\Services\SettingsStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCompactorSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 8, 'glass' => 5, 'paper' => 3]);
        // Isolated testing file (COMPACTOR_SETTINGS_FILENAME in phpunit.xml),
        // removed so every test starts from the defaults.
        $path = app(CompactorSettingsService::class)->path();
        if (file_exists($path)) {
            unlink($path);
        }
    }

    private function actingAsRole(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role), 'email' => "compactor-{$role}@test.local", 'phone' => '0121112233',
            'password_hash' => bcrypt('password'), 'role' => $role,
            'is_verified' => 1, 'total_points' => 0,
        ]);
        Sanctum::actingAs($user, ['*']);
        return $user;
    }

    public function test_defaults_are_three_of_each(): void
    {
        $this->actingAsRole('admin');

        $this->getJson('/api/admin/compactor-settings')
            ->assertOk()
            ->assertExactJson(['success' => true, 'settings' => ['plastic' => 3, 'aluminum' => 3, 'points_plastic' => 5, 'points_aluminum' => 8]]);
    }

    public function test_update_persists_and_is_read_back(): void
    {
        $this->actingAsRole('admin');

        $this->putJson('/api/admin/compactor-settings', ['plastic' => 4, 'aluminum' => 6])
            ->assertOk()
            ->assertJson(['success' => true, 'settings' => ['plastic' => 4, 'aluminum' => 6]]);

        $this->getJson('/api/admin/compactor-settings')
            ->assertOk()
            ->assertExactJson(['success' => true, 'settings' => ['plastic' => 4, 'aluminum' => 6, 'points_plastic' => 5, 'points_aluminum' => 8]]);
    }

    public function test_points_default_follow_ultra_rvm(): void
    {
        app(RewardConfigService::class)->save(['plastic' => 6, 'aluminum' => 9]);
        $settings = app(CompactorSettingsService::class)->load();

        $this->assertSame(6, $settings['points_plastic']);
        $this->assertSame(9, $settings['points_aluminum']);
        $this->assertSame(6, app(SettingsStore::class)->get('compactor_settings')['points_plastic']);
        $this->assertSame(9, app(SettingsStore::class)->get('compactor_settings')['points_aluminum']);
    }

    public function test_first_load_freezes_points_before_any_explicit_compactor_save(): void
    {
        app(RewardConfigService::class)->save(['plastic' => 6, 'aluminum' => 9]);
        app(CompactorSettingsService::class)->load();
        app(RewardConfigService::class)->save(['plastic' => 20, 'aluminum' => 30]);

        $settings = app(CompactorSettingsService::class)->load();
        $this->assertSame(6, $settings['points_plastic']);
        $this->assertSame(9, $settings['points_aluminum']);
    }

    public function test_capacity_only_database_settings_are_upgraded_once(): void
    {
        app(SettingsStore::class)->put('compactor_settings', ['plastic' => 4, 'aluminum' => 7]);
        app(RewardConfigService::class)->save(['plastic' => 6, 'aluminum' => 9]);
        $settings = app(CompactorSettingsService::class)->load();
        $this->assertSame(4, $settings['plastic']);
        $this->assertSame(7, $settings['aluminum']);
        $this->assertSame(6, $settings['points_plastic']);
        $this->assertSame(9, $settings['points_aluminum']);
        app(RewardConfigService::class)->save(['plastic' => 20, 'aluminum' => 30]);
        $this->assertEquals($settings, app(CompactorSettingsService::class)->load());
        $this->assertEquals($settings, app(SettingsStore::class)->get('compactor_settings'));
    }

    public function test_admin_saves_compactor_points(): void
    {
        $this->actingAsRole('admin');
        $this->putJson('/api/admin/compactor-settings', [
            'plastic' => 3, 'aluminum' => 3, 'points_plastic' => 4, 'points_aluminum' => 11,
        ])->assertOk()->assertJsonPath('settings.points_aluminum', 11)->assertJsonPath('settings.points_plastic', 4);

        $log = AdminLog::where('action', 'update_compactor_settings')->sole();
        $details = json_decode($log->details, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(4, $details['params']['points_plastic']);
        $this->assertSame(11, $details['params']['points_aluminum']);
        app(RewardConfigService::class)->save(['plastic' => 25, 'aluminum' => 30]);
        $this->getJson('/api/admin/compactor-settings')->assertJsonPath('settings.points_aluminum', 11);
    }

    public function test_capacity_only_saves_preserve_independent_points(): void
    {
        $this->actingAsRole('admin');
        $service = app(CompactorSettingsService::class);
        $service->save(['plastic' => 3, 'aluminum' => 3, 'points_plastic' => 0, 'points_aluminum' => 9999]);
        $service->save(['plastic' => 4, 'aluminum' => 6]);
        $this->assertSame(0, $service->load()['points_plastic']);
        $this->assertSame(9999, $service->load()['points_aluminum']);

        $this->putJson('/api/admin/compactor-settings', ['plastic' => 5, 'aluminum' => 7])
            ->assertOk()->assertJsonPath('settings.points_plastic', 0)->assertJsonPath('settings.points_aluminum', 9999);
    }

    public function test_rejects_negative_points(): void
    {
        $this->actingAsRole('admin');
        $this->putJson('/api/admin/compactor-settings', ['plastic' => 3, 'aluminum' => 3, 'points_plastic' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors('points_plastic');
        $this->assertDatabaseCount('admin_logs', 0);
    }

    public function test_points_require_integers_within_the_allowed_range(): void
    {
        $this->actingAsRole('admin');
        foreach ([10000, 1.5, null, 'invalid'] as $value) {
            $this->putJson('/api/admin/compactor-settings', ['plastic' => 3, 'aluminum' => 3, 'points_aluminum' => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('points_aluminum');
        }
        $this->putJson('/api/admin/compactor-settings', ['plastic' => 3, 'aluminum' => 3, 'points_plastic' => '0', 'points_aluminum' => '9999'])
            ->assertOk()->assertJsonPath('settings.points_plastic', 0)->assertJsonPath('settings.points_aluminum', 9999);
    }

    public function test_missing_or_invalid_ultra_rewards_seed_documented_defaults(): void
    {
        app(RewardConfigService::class)->save(['plastic' => -1]);
        $settings = app(CompactorSettingsService::class)->load();
        $this->assertSame(5, $settings['points_plastic']);
        $this->assertSame(8, $settings['points_aluminum']);
    }

    public function test_explicit_ultra_zero_points_are_seeded_and_preserved(): void
    {
        app(RewardConfigService::class)->save(['plastic' => 0, 'aluminum' => 0]);
        $service = app(CompactorSettingsService::class);
        $this->assertSame(0, $service->load()['points_plastic']);
        $this->assertSame(0, $service->load()['points_aluminum']);
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 8]);
        $this->assertSame(0, $service->load()['points_plastic']);
        $this->assertSame(0, $service->load()['points_aluminum']);
    }

    public function test_values_must_be_whole_numbers_from_1_to_10(): void
    {
        $this->actingAsRole('admin');

        foreach ([[0, 3], [3, 11], ['x', 3], [2.5, 3], [null, 3]] as [$plastic, $aluminum]) {
            $this->putJson('/api/admin/compactor-settings', ['plastic' => $plastic, 'aluminum' => $aluminum])
                ->assertStatus(422);
        }
        $this->getJson('/api/admin/compactor-settings')
            ->assertJson(['settings' => ['plastic' => 3, 'aluminum' => 3]]);
    }

    public function test_only_admins_can_change_it(): void
    {
        $this->actingAsRole('user');

        $this->putJson('/api/admin/compactor-settings', ['plastic' => 5, 'aluminum' => 5])->assertStatus(403);
    }

    public function test_point_settings_are_not_treated_as_material_capacities(): void
    {
        $service = app(CompactorSettingsService::class);
        $service->save(['plastic' => 4, 'aluminum' => 7, 'points_plastic' => 2, 'points_aluminum' => 11]);
        $this->assertSame(4, $service->capacityFor('plastic'));
        $this->assertNull($service->capacityFor('points_plastic'));
        $this->assertNull($service->capacityFor('paper'));
    }

    public function test_deposit_sends_the_admin_maximum_for_that_material(): void
    {
        app(CompactorSettingsService::class)->save(['plastic' => 5, 'aluminum' => 2]);
        $this->mock(AiService::class, function ($mock) {
            $mock->shouldReceive('deposit')->once()->with('plastic', false, 5)->andReturn([
                'status' => 200, 'body' => ['accepted' => true, 'job_id' => 'j1', 'will_flush' => false, 'eta_seconds' => 10],
            ]);
            $mock->shouldReceive('deposit')->once()->with('aluminum', true, 2)->andReturn([
                'status' => 200, 'body' => ['accepted' => true, 'job_id' => 'j2', 'will_flush' => true, 'eta_seconds' => 34],
            ]);
        });

        $this->postJson('/api/hardware/deposit', ['material' => 'plastic', 'allow_flush' => false])->assertOk();
        $this->postJson('/api/hardware/deposit', ['material' => 'aluminum', 'allow_flush' => true])->assertOk();
    }

    public function test_state_tells_the_kiosk_the_limits(): void
    {
        app(CompactorSettingsService::class)->save(['plastic' => 4, 'aluminum' => 7]);
        $this->mock(AiService::class, function ($mock) {
            $mock->shouldReceive('state')->once()->andReturn([
                'status' => 200, 'body' => ['profile' => '2bin', 'chamber_material' => null, 'chamber_count' => 0],
            ]);
        });

        $this->getJson('/api/hardware/state')
            ->assertOk()
            ->assertExactJson(['profile' => '2bin', 'chamber_material' => null, 'chamber_count' => 0, 'limits' => ['plastic' => 4, 'aluminum' => 7]]);
    }
}
