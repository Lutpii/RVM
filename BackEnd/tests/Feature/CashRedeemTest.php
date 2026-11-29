<?php
// BackEnd/tests/Feature/CashRedeemTest.php
namespace Tests\Feature;

use App\Models\User;
use App\Services\CashRedeemSettingsService;
use App\Services\CashOut\CashOutSettings;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CashRedeemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
        $path = app(CashRedeemSettingsService::class)->path();
        if (file_exists($path)) {
            unlink($path);
        }
    }

    private function makeUser(array $overrides = []): User
    {
        static $seq = 0;
        $seq++;
        return User::create(array_merge([
            'name' => 'User ' . $seq, 'email' => "cashuser{$seq}@test.local", 'phone' => '0198765' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'password_hash' => bcrypt('password'), 'role' => 'user',
            'is_verified' => 1, 'total_points' => 1000,
        ], $overrides));
    }

    private function cashInput(array $values): array
    {
        return array_merge([
            'operation_id' => (string) Str::uuid(),
            'settings_version' => app(CashOutSettings::class)->get()['version'],
            'destination_type' => 'ewallet',
        ], $values);
    }

    public function test_reward_rate_returns_defaults_when_nothing_configured(): void
    {
        $this->makeUser();
        Sanctum::actingAs(User::first(), ['*']);

        $this->getJson('/api/user/reward-rate')
            ->assertOk()
            ->assertJson(['success' => true, 'rate' => ['points' => 100, 'rm' => 0.10], 'min_points' => 500]);
    }

    public function test_redeem_succeeds_and_decrements_points_and_records_history(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => "Touch 'n Go eWallet", 'account' => '0123456789',
        ]))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_points', 500)
            ->assertJsonPath('redemption.amount_sen', 50);

        $this->assertEquals(500, $user->fresh()->total_points);

        $redemption = \App\Models\RewardRedemption::first();
        $this->assertNotNull($redemption);
        $this->assertNull($redemption->reward_item_id);
        $this->assertEquals('Cash Redemption', $redemption->reward_name);
        $this->assertEquals(500, $redemption->points_spent);
        $this->assertEquals(0.5, $redemption->cash_amount_rm);
        $this->assertEquals("Touch 'n Go eWallet", $redemption->ewallet_provider);
        $this->assertEquals('60123456789', $redemption->ewallet_account);

        $history = \App\Models\PointsHistory::where('user_id', $user->id)->where('type', 'redeemed')->first();
        $this->assertNotNull($history);
        $this->assertEquals(-500, $history->points_change);
        $this->assertEquals(500, $history->balance_after);
    }

    public function test_redeem_fails_below_minimum_points(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 100, 'provider' => 'GrabPay', 'account' => '0123456789',
        ]))->assertStatus(422);

        $this->assertEquals(1000, $user->fresh()->total_points);
    }

    public function test_redeem_fails_when_points_not_a_multiple_of_the_conversion_unit(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 550, 'provider' => 'GrabPay', 'account' => '0123456789',
        ]))->assertStatus(422);

        $this->assertEquals(1000, $user->fresh()->total_points);
    }

    public function test_redeem_fails_with_422_for_insufficient_points(): void
    {
        $user = $this->makeUser(['total_points' => 100]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => 'GrabPay', 'account' => '0123456789',
        ]))->assertStatus(422);

        $this->assertEquals(100, $user->fresh()->total_points);
    }

    public function test_redeem_fails_for_an_unsupported_ewallet_provider(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => 'RandomWallet', 'account' => '0123456789',
        ]))->assertStatus(422);
    }

    public function test_redeem_is_blocked_when_authenticated_via_kiosk_token(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);

        $machine = \App\Models\RvmMachine::create([
            'machine_code' => 'RVM-CASH-KIOSK-' . uniqid(), 'name' => 'Kiosk Test Machine',
            'location_name' => 'Test Lobby', 'status' => 'active',
        ]);
        $kioskToken = 'kiosk-' . uniqid();
        \App\Models\QrSession::create([
            'machine_id' => $machine->id, 'qr_token' => 'qr-' . uniqid(),
            'kiosk_token' => $kioskToken, 'status' => 'scanned',
            'scanned_by' => $user->id, 'expires_at' => now()->addMinutes(5),
        ]);

        $this->withHeaders(['X-Kiosk-Token' => $kioskToken])
            ->postJson('/api/user/redeem', $this->cashInput([
                'points' => 500, 'provider' => 'GrabPay', 'account' => '0123456789',
            ]))
            ->assertStatus(403);

        $this->assertEquals(1000, $user->fresh()->total_points);
        $this->assertEquals(0, \App\Models\RewardRedemption::count());
    }

    public function test_cash_redemption_history_returns_only_the_authenticated_users_cash_redemptions(): void
    {
        $user = $this->makeUser(['total_points' => 1000]);
        $otherUser = $this->makeUser(['total_points' => 1000]);
        Sanctum::actingAs($user, ['*']);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => 'Boost', 'account' => '0123456789',
        ]))->assertCreated();

        Sanctum::actingAs($otherUser, ['*']);
        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => 'Boost', 'account' => '0198765432',
        ]))->assertCreated();

        Sanctum::actingAs($user, ['*']);
        $res = $this->getJson('/api/user/redemptions')->assertOk();
        $redemptions = $res->json('redemptions');

        $this->assertCount(1, $redemptions);
        $this->assertEquals(500, $redemptions[0]['points_spent']);
        $this->assertEquals(50, $redemptions[0]['amount_sen']);
        $this->assertEquals('pending', $redemptions[0]['status']);
    }

    public function test_admin_configured_settings_are_reflected_in_rate_and_redeem(): void
    {
        app(CashRedeemSettingsService::class)->save([
            'points_per_unit' => 200, 'rm_per_unit' => 0.25, 'min_points' => 1000,
        ]);

        $user = $this->makeUser(['total_points' => 5000]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/user/reward-rate')
            ->assertOk()
            ->assertJson(['success' => true, 'rate' => ['points' => 200, 'rm' => 0.25], 'min_points' => 1000]);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 1000, 'provider' => 'GrabPay', 'account' => '0123456789',
        ]))->assertCreated()->assertJsonPath('redemption.amount_sen', 125);

        $this->postJson('/api/user/redeem', $this->cashInput([
            'points' => 500, 'provider' => 'GrabPay', 'account' => '0123456789',
        ]))->assertStatus(422);
    }
}
