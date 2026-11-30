<?php
// BackEnd/tests/Feature/WeighAwardsConfiguredPointsTest.php
namespace Tests\Feature;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\RewardConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeighAwardsConfiguredPointsTest extends TestCase
{
    use RefreshDatabase;

    private function makeActiveSession(): RecyclingSession
    {
        $user = User::create([
            'name' => 'User', 'email' => 'user@test.local', 'phone' => '0123456789',
            'password_hash' => bcrypt('password'), 'role' => 'user',
            'is_verified' => 1, 'total_points' => 0,
        ]);
        $machine = RvmMachine::create([
            'machine_code' => 'RVM-TEST-' . uniqid(), 'name' => 'Test Machine',
            'location_name' => 'Test Lobby', 'status' => 'active',
        ]);
        $machine->forceFill(['api_key_hash' => hash('sha256', 'weigh-test-key')])->save();
        $this->withHeader('X-Machine-Key', 'weigh-test-key');
        $session = RecyclingSession::create([
            'session_code' => 'SESS-' . uniqid(), 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 0,
        ]);
        Sanctum::actingAs($user, ['*']);
        return $session;
    }

    public function test_weigh_awards_the_configured_amount_for_the_detected_material(): void
    {
        app(RewardConfigService::class)->save([
            'plastic' => 10, 'aluminum' => 12, 'glass' => 7, 'paper' => 4,
        ]);
        $session = $this->makeActiveSession();
        $item = $session->items()->create(['machine_id' => $session->machine_id,
            'user_id' => $session->user_id, 'status' => SessionItem::CLASSIFIED, 'material' => 'aluminum']);

        $this->postJson('/api/transactions/weigh', [
            'session_code' => $session->session_code,
            'item_id' => $item->id,
            'ai_detected_type' => 'aluminum',
        ])
            ->assertOk()
            ->assertJsonPath('quoted_points', 12);
    }

    public function test_weigh_refuses_unknown_material_instead_of_quoting_random_points(): void
    {
        app(RewardConfigService::class)->save([
            'plastic' => 10, 'aluminum' => 12, 'glass' => 7, 'paper' => 4,
        ]);
        $session = $this->makeActiveSession();
        $item = $session->items()->create(['machine_id' => $session->machine_id,
            'user_id' => $session->user_id, 'status' => SessionItem::REJECTED, 'material' => 'unknown',
            'reject_reason' => 'not_recognised']);

        $this->postJson('/api/transactions/weigh', [
            'session_code' => $session->session_code,
            'item_id' => $item->id,
            'ai_detected_type' => 'unknown',
        ])->assertStatus(409);

        $this->assertNull($item->fresh()->quoted_points);
    }
}
