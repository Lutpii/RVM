<?php

namespace Tests\Feature;

use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserPlatformImpactTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $user = User::create(['name' => 'Impact', 'email' => 'platform-impact@example.test', 'is_verified' => true]);
        Sanctum::actingAs($user);
        $rvm = RvmMachine::rvmOnly()->firstOrFail();
        $session = RecyclingSession::create([
            'session_code' => 'IMPACT', 'user_id' => $user->id, 'machine_id' => $rvm->id, 'status' => 'completed',
        ]);
        Transaction::create([
            'session_id' => $session->id, 'user_id' => $user->id, 'machine_id' => $rvm->id,
            'material_selected' => 'aluminum', 'is_valid' => true,
        ]);

        $batch = CompactorBatch::create([
            'user_id' => $user->id, 'machine_id' => $this->machine('compactor')->id,
            'plastic_count' => 6, 'aluminum_count' => 4, 'points_earned' => 160, 'carbon_kg' => 0.976,
        ]);
        $deposit = ComposterDeposit::create([
            'user_id' => $user->id, 'machine_id' => $this->machine('composter')->id,
            'weight_kg' => 2.5, 'points_earned' => 25, 'carbon_kg' => 1.1,
        ]);
        foreach (['compactor' => $batch, 'composter' => $deposit] as $source => $activity) {
            \App\Models\DemoPointsHistory::forceCreate(['user_id' => $user->id, 'source_kind' => $source, 'source_id' => $activity->id,
                'points_change' => $activity->points_earned, 'balance_after' => 200, 'type' => 'earned', 'event_key' => 'impact-'.$source]);
            PointsHistory::create([
                'user_id' => $user->id, 'source' => $source, 'source_id' => $activity->id,
                'points_change' => $activity->points_earned, 'balance_after' => 200, 'type' => 'earned',
            ]);
        }
    }

    public function test_me_includes_platform_carbon_only_on_enabled_opt_in(): void
    {
        config(['platform.enabled' => true]);
        $this->getJson('/api/auth/me?platform=1')->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);

        config(['platform.enabled' => false]);
        $this->getJson('/api/auth/me?platform=1')->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
    }

    public function test_x_platform_header_opts_in_like_the_query_param(): void
    {
        config(['platform.enabled' => true]);
        $this->getJson('/api/auth/me', ['X-Platform' => '1'])->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
        $this->getJson('/api/user/account-summary', ['X-Platform' => '1'])->assertOk()
            ->assertJsonPath('summary.carbon_saved_kg', 0.226);
        // Plan v6 Task 5a / design section 10 Q2: opt-in cannot expose demo activity on a normal phone.
        $this->getJson('/api/user/points-history', ['X-Platform' => '1'])->assertOk()->assertJsonCount(0, 'history.data');
        $this->getJson('/api/user/points-history?platform=1')->assertOk()->assertJsonCount(0, 'history.data');

        $user = User::where('email', 'platform-impact@example.test')->firstOrFail();
        $user->forceFill(['account_role' => 'demo'])->save();
        Sanctum::actingAs($user);
        $this->getJson('/api/user/points-history', ['X-Platform' => '1'])->assertOk()->assertJsonCount(2, 'history.data');
        $this->getJson('/api/user/points-history?platform=1')->assertOk()->assertJsonCount(2, 'history.data');
    }

    public function test_login_returns_platform_carbon_so_the_card_does_not_jump(): void
    {
        config(['platform.enabled' => true]);
        User::where('email', 'platform-impact@example.test')->update(['password_hash' => \Illuminate\Support\Facades\Hash::make('secret-pass-1')]);

        $this->postJson('/api/auth/login', ['email' => 'platform-impact@example.test', 'password' => 'secret-pass-1'], ['X-Platform' => '1'])
            ->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
        $this->postJson('/api/auth/login', ['email' => 'platform-impact@example.test', 'password' => 'secret-pass-1'])
            ->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
    }

    public function test_google_exchange_refreshes_platform_carbon(): void
    {
        config(['platform.enabled' => true]);
        $user = User::where('email', 'platform-impact@example.test')->firstOrFail();
        \Illuminate\Support\Facades\Cache::put('oauth_code:abc', ['token' => 't', 'user' => ['id' => $user->id, 'total_carbon_saved' => 0.226]], 60);

        $this->postJson('/api/auth/google/exchange', ['code' => 'abc'], ['X-Platform' => '1'])
            ->assertOk()->assertJsonPath('user.total_carbon_saved', 0.226);
    }

    public function test_account_summary_excludes_demo_origins_even_for_platform_clients(): void
    {
        config(['platform.enabled' => true]);
        $this->getJson('/api/user/account-summary?platform=1')->assertOk()
            ->assertJsonPath('summary.items_recycled', 1)
            ->assertJsonPath('summary.carbon_saved_kg', 0.226)
            ->assertJsonPath('summary.earned_this_month', 0);
        $this->getJson('/api/user/account-summary')->assertOk()
            ->assertJsonPath('summary.carbon_saved_kg', 0.23)
            ->assertJsonPath('summary.earned_this_month', 0);
    }

    public function test_demo_month_totals_match_history_platform_opt_in(): void
    {
        $user = User::where('email', 'platform-impact@example.test')->firstOrFail();
        $user->forceFill(['account_role' => 'demo', 'demo_total_points' => 210])->save();
        foreach ([['item', 40], ['cash_out', -5], ['compactor', -7], ['composter', -3]] as $i => [$kind, $points]) {
            \App\Models\DemoPointsHistory::forceCreate(['user_id' => $user->id, 'source_kind' => $kind,
                'points_change' => $points, 'balance_after' => 210, 'type' => $points > 0 ? 'earned' : 'redeemed',
                'event_key' => 'summary-opt-in-'.$i]);
        }
        \App\Models\DemoPointsHistory::forceCreate(['user_id' => $user->id, 'source_kind' => 'item',
            'points_change' => 99, 'balance_after' => 99, 'type' => 'earned', 'event_key' => 'summary-old',
            'created_at' => now()->startOfMonth()->subDay()]);
        Sanctum::actingAs($user);

        foreach ([[true, '', [], false], [true, '?platform=0', [], false],
            [true, '?platform=1', [], true], [true, '', ['X-Platform' => '1'], true],
            [false, '?platform=1', [], false], [false, '', ['X-Platform' => '1'], false]] as [$enabled, $query, $headers, $optIn]) {
            config(['platform.enabled' => $enabled]);
            $this->getJson('/api/user/points-history'.$query, $headers)->assertOk()
                ->assertJsonPath('history.total', $optIn ? 7 : 3);
            $this->getJson('/api/user/account-summary'.$query, $headers)->assertOk()
                ->assertJsonPath('summary.currency', 'demo')
                ->assertJsonPath('summary.display_points', 210)
                ->assertJsonPath('summary.earned_this_month', $optIn ? 225 : 40)
                ->assertJsonPath('summary.redeemed_this_month', $optIn ? 15 : 5);
        }
    }

    public function test_points_history_describes_simulated_credits_in_three_locales(): void
    {
        config(['platform.enabled' => true]);
        // Simulated copy belongs to a demo viewer, never a normal user's phone (Task 5a / section 10 Q2).
        $user = User::where('email', 'platform-impact@example.test')->firstOrFail();
        $user->forceFill(['account_role' => 'demo'])->save();
        Sanctum::actingAs($user);
        $expected = [
            'en' => ['Composter: 2.5 kg food waste', 'Compactor batch: 10 items'],
            'my' => ['Pengompos: 2.5 kg sisa makanan', 'Kelompok pemadat: 10 barang'],
            'id' => ['Composter: 2.5 kg sisa makanan', 'Batch compactor: 10 barang'],
        ];

        foreach ($expected as $locale => [$composter, $compactor]) {
            $this->getJson('/api/user/points-history?platform=1', ['X-App-Locale' => $locale])->assertOk()
                ->assertJsonPath('history.data.0.source', 'composter')
                ->assertJsonPath('history.data.0.is_demo', true)
                ->assertJsonPath('history.data.0.description', $composter)
                ->assertJsonPath('history.data.1.source', 'compactor')
                ->assertJsonPath('history.data.1.is_demo', true)
                ->assertJsonPath('history.data.1.description', $compactor);
        }

        $this->getJson('/api/user/points-history')->assertOk()->assertJsonCount(0, 'history.data');
        config(['platform.enabled' => false]);
        $this->getJson('/api/user/points-history?platform=1')->assertOk()->assertJsonCount(0, 'history.data');
    }

    private function machine(string $type): RvmMachine
    {
        return RvmMachine::create(['machine_code' => 'IMPACT-' . $type, 'name' => $type, 'machine_type' => $type, 'is_demo' => true]);
    }
}
