<?php

namespace Tests\Feature\Security;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\RewardConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ItemClassifyQuoteTest extends TestCase
{
    use \Tests\Feature\Concerns\DrivesDemoKiosk;
    use RefreshDatabase;

    private RecyclingSession $session;
    private SessionItem $item;
    private int $transactionLevel;
    private array $aiResult = [];
    private string $profile = '2bin';
    private string $imagePath;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rvm.machine_auth_enforce' => false, 'services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        // AiService reads storage_path(app/public), rather than the disk root.
        // Use an isolated real file to exercise multipart classification itself.
        $this->imagePath = 'captures/task3-' . uniqid() . '.jpg';
        if (!is_dir(storage_path('app/public/captures'))) mkdir(storage_path('app/public/captures'), 0777, true);
        file_put_contents(storage_path('app/public/' . $this->imagePath), 'server-camera-image');
        $user = User::create(['name' => 'Quote user', 'email' => 'quote@test.local', 'is_verified' => true, 'total_points' => 50]);
        $machine = RvmMachine::create([
            'machine_code' => 'QUOTE', 'name' => 'Quote kiosk', 'location_name' => 'Lobby',
            'machine_type' => 'rvm', 'status' => 'active',
        ]);
        $machine->forceFill(['api_key_hash' => hash('sha256', 'quote-key')])->save();
        $this->session = RecyclingSession::create([
            'session_code' => 'QUOTE-SESSION', 'machine_id' => $machine->id, 'user_id' => $user->id,
            'status' => 'active', 'started_at' => now(),
        ]);
        Sanctum::actingAs($user);
        $this->withHeader('X-Machine-Key', 'quote-key');
        $this->item = $this->capturedItem();
        $this->transactionLevel = DB::transactionLevel();
        Http::fake([
            'http://machine.test/classify' => function ($request) {
                $this->assertSame($this->transactionLevel, DB::transactionLevel(), 'AI HTTP outside retried transactions');
                return Http::response($this->aiResult + ['material' => 'plastic', 'confidence' => 0.9123, 'mock' => false], 200);
            },
            'http://machine.test/state' => fn () => $this->profile === 'legacy'
                ? Http::response([], 404) : Http::response(['profile' => $this->profile], 200),
            'http://machine.test/sort' => Http::response(['success' => true], 200),
        ]);
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 80, 'glass' => 7, 'paper' => 0]);
    }

    private function capturedItem(?RecyclingSession $session = null): SessionItem
    {
        $session ??= $this->session;
        return $session->items()->create([
            'machine_id' => $session->machine_id, 'user_id' => $session->user_id,
            'image_path' => $this->imagePath, 'status' => SessionItem::CAPTURED,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->imagePath) && is_file(storage_path('app/public/' . $this->imagePath))) {
            unlink(storage_path('app/public/' . $this->imagePath));
        }
        parent::tearDown();
    }

    private function fakeAi(array $result = [], string $profile = '2bin'): void
    {
        $this->aiResult = $result;
        $this->profile = $profile;
    }

    private function postStep(string $step, array $extra = [])
    {
        return $this->postJson('/api/transactions/' . $step, $extra + [
            'session_code' => $this->session->session_code, 'item_id' => $this->item->id,
        ]);
    }

    public function test_classify_stores_server_result_on_item(): void
    {
        $this->postStep('classify', ['image_path' => 'captures/forged.jpg', 'material_selected' => 'aluminum'])
            ->assertOk()->assertJsonPath('item_id', $this->item->id)->assertJsonPath('material', 'plastic')
            ->assertJsonPath('confidence', 0.9123)->assertJsonPath('accepted', true)->assertJsonPath('reason', null);
        $this->assertDatabaseHas('session_items', [
            'id' => $this->item->id, 'status' => 'classified', 'material' => 'plastic',
            'confidence' => 0.9123, 'is_mock' => false, 'image_path' => $this->imagePath,
        ]);
        Http::assertSent(fn ($r) => $r->url() === 'http://machine.test/classify'
            && str_contains($r->body(), 'server-camera-image'));
        $this->assertDatabaseHas('detection_logs', ['session_id' => $this->session->id,
            'image_path' => $this->imagePath, 'ai_detected_type' => 'plastic', 'is_mock' => false]);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_repeated_classify_reuses_stored_result(): void
    {
        $first = $this->postStep('classify')->assertOk();
        $this->fakeAi(['material' => 'aluminum']);
        $again = $this->postStep('classify', ['image_path' => 'captures/other.jpg'])->assertOk();
        $this->assertSame($first->json(), $again->json());
        Http::assertSentCount(2); // one classify + one profile probe, no retry HTTP
        $this->assertDatabaseCount('detection_logs', 1);
    }

    /** @dataProvider rejectedResults */
    public function test_real_item_rejects_untrusted_or_unsupported_result(array $result, string $profile, string $reason): void
    {
        $this->fakeAi($result, $profile);
        $this->postStep('classify')->assertOk()->assertJsonPath('accepted', false)->assertJsonPath('reason', $reason);
        $this->assertDatabaseHas('session_items', ['id' => $this->item->id, 'status' => 'rejected', 'reject_reason' => $reason]);
        $this->postStep('weigh')->assertStatus(409);
        $this->assertNull($this->item->fresh()->quoted_points);
        $this->assertDatabaseCount('transactions', 0);
    }

    public static function rejectedResults(): array
    {
        return [
            'mock' => [['mock' => true], '2bin', 'ai_unavailable'],
            'unknown' => [['material' => 'unknown'], '2bin', 'not_recognised'],
            'reject' => [['material' => 'reject'], '2bin', 'not_recognised'],
            'unsupported' => [['material' => 'glass'], '2bin', 'not_supported'],
            'unsupported-simulation' => [['material' => 'glass'], 'legacy', 'not_supported'],
            'invalid' => [['material' => 'banana'], 'legacy', 'not_supported'],
            'profile-unavailable' => [[], 'unavailable', 'ai_unavailable'],
        ];
    }

    public function test_mock_result_rejects_real_item(): void
    {
        $this->fakeAi(['mock' => true]);
        $this->postStep('classify')->assertOk()->assertJsonPath('accepted', false)->assertJsonPath('reason', 'ai_unavailable');
        $this->assertTrue($this->item->fresh()->is_mock);
        $this->postStep('classify')->assertOk()->assertJsonPath('accepted', false);
        $this->assertDatabaseCount('detection_logs', 1);
    }

    public function test_unknown_material_rejects_real_item(): void
    {
        $this->fakeAi(['material' => 'unknown']);
        $this->postStep('classify', ['material_selected' => 'plastic'])->assertOk()
            ->assertJsonPath('material', 'unknown')->assertJsonPath('accepted', false)->assertJsonPath('reason', 'not_recognised');
    }

    public function test_missing_capture_fails_closed_without_using_client_image(): void
    {
        unlink(storage_path('app/public/' . $this->imagePath));
        $this->postStep('classify', ['image_path' => 'captures/forged.jpg'])->assertOk()
            ->assertJsonPath('accepted', false)->assertJsonPath('reason', 'ai_unavailable');
        $this->assertTrue($this->item->fresh()->is_mock);
        Http::assertNothingSent();
    }

    public function test_weigh_ignores_client_material(): void
    {
        $this->postStep('classify')->assertOk();
        $this->postStep('weigh', ['material_selected' => 'aluminum', 'ai_detected_type' => 'aluminum', 'points_earned' => 9999])
            ->assertOk()->assertJsonPath('item_id', $this->item->id)->assertJsonPath('material', 'plastic')
            ->assertJsonPath('quoted_points', 5)->assertJsonPath('points_earned', 5);
        $this->assertSame(5, $this->item->fresh()->quoted_points);
        $this->assertSame(50, (int) $this->session->user->fresh()->total_points);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_weigh_quote_is_set_once(): void
    {
        $this->postStep('classify')->assertOk();
        $this->postStep('weigh')->assertOk()->assertJsonPath('quoted_points', 5);
        app(RewardConfigService::class)->save(['plastic' => 999]);
        $this->postStep('weigh')->assertOk()->assertJsonPath('quoted_points', 5);
        $this->assertSame(5, $this->item->fresh()->quoted_points);
    }

    public function test_zero_quote_is_not_recomputed(): void
    {
        $this->fakeAi(['material' => 'paper'], 'legacy');
        $this->postStep('classify')->assertOk()->assertJsonPath('accepted', true);
        $this->postStep('weigh')->assertOk()->assertJsonPath('quoted_points', 0);
        app(RewardConfigService::class)->save(['paper' => 99]);
        $this->postStep('weigh')->assertOk()->assertJsonPath('quoted_points', 0);
    }

    /** @dataProvider itemSteps */
    public function test_item_of_another_session_is_refused(string $step): void
    {
        $otherSession = RecyclingSession::create([
            'session_code' => 'OTHER', 'user_id' => $this->session->user_id,
            'machine_id' => $this->session->machine_id, 'status' => 'active',
        ]);
        $other = $this->capturedItem($otherSession);
        $this->postStep($step, ['item_id' => $other->id, 'material_selected' => 'plastic', 'ai_detected_type' => 'unknown'])
            ->assertNotFound();
        $this->assertSame('captured', $other->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('detection_logs', 0);
        Http::assertNothingSent();
    }

    public static function itemSteps(): array
    {
        return [['classify'], ['weigh'], ['reject']];
    }

    /** @dataProvider itemSteps */
    public function test_item_id_is_required(string $step): void
    {
        $this->postStep($step, ['item_id' => null, 'material_selected' => 'plastic', 'ai_detected_type' => 'unknown'])
            ->assertStatus(422)->assertJsonValidationErrors('item_id');
        Http::assertNothingSent();
    }

    /** @dataProvider terminalSteps */
    public function test_terminal_item_cannot_be_reclassified_quoted_or_rejected(string $step, string $status): void
    {
        $this->item->update(['status' => $status, 'material' => 'plastic', 'quoted_points' => 5]);
        $this->postStep($step, ['material_selected' => 'plastic', 'ai_detected_type' => 'plastic'])->assertStatus(409);
        $this->assertSame($status, $this->item->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
        Http::assertNothingSent();
    }

    public static function terminalSteps(): array
    {
        $cases = [];
        foreach (['classify', 'weigh', 'reject'] as $step) {
            foreach (['deposit_pending', 'dropped', 'needs_check', 'credited', 'expired'] as $status) {
                $cases[$step . '-' . $status] = [$step, $status];
            }
        }
        return $cases;
    }

    public function test_captured_item_cannot_be_quoted(): void
    {
        $this->postStep('weigh')->assertStatus(409);
        $this->assertNull($this->item->fresh()->quoted_points);
    }

    public function test_demo_classification_and_quote_need_no_hardware(): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        $this->item->update(['image_path' => null]);
        $this->onDemoKiosk($this->session);
        $this->postStep('classify', ['demo_material' => 'plastic'])->assertOk()
            ->assertJsonPath('accepted', true)->assertJsonPath('mock', true)->assertJsonPath('material', 'plastic');
        $this->postStep('weigh')->assertOk();
        $this->assertNotNull($this->item->fresh()->quoted_points);
        Http::assertNothingSent();
    }

    /** @dataProvider demoChoices */
    public function test_demo_classification_uses_the_visitors_choice(string $choice, bool $accepted, ?string $reason): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        $this->item->update(['image_path' => null]);
        $this->onDemoKiosk($this->session);
        $result = $this->postStep('classify', ['demo_material' => $choice])->assertOk()
            ->assertJsonPath('material', $choice)->assertJsonPath('accepted', $accepted)
            ->assertJsonPath('reason', $reason)->assertJsonPath('mock', true);
        $this->assertGreaterThanOrEqual(0.88, $result->json('confidence'));
        $this->assertLessThanOrEqual(0.98, $result->json('confidence'));
        $this->assertDatabaseHas('session_items', ['id' => $this->item->id, 'material' => $choice, 'is_mock' => true]);
        Http::assertNothingSent();
    }

    public static function demoChoices(): array
    {
        return [
            'plastic' => ['plastic', true, null], 'aluminum' => ['aluminum', true, null],
            'paper' => ['paper', true, null], 'glass is not taken' => ['glass', false, 'not_supported'],
        ];
    }

    public function test_real_session_ignores_demo_choice(): void
    {
        $this->postStep('classify', ['demo_material' => 'aluminum'])->assertOk()
            ->assertJsonPath('material', 'plastic')->assertJsonPath('mock', false);
    }

    public function test_unknown_demo_choice_is_refused(): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        $this->withHeader('X-Machine-Key', '');
        $this->postStep('classify', ['demo_material' => 'gold'])->assertStatus(422);
        $this->assertSame(SessionItem::CAPTURED, $this->item->fresh()->status);
    }

    public function test_reject_uses_stored_evidence_and_is_idempotent(): void
    {
        $this->postStep('classify')->assertOk();
        $body = ['material_selected' => 'aluminum', 'ai_detected_type' => 'aluminum', 'ai_confidence' => 0.01, 'image_path' => 'captures/forged.jpg'];
        $first = $this->postStep('reject', $body)->assertOk()->assertJsonPath('item_id', $this->item->id)
            ->assertJsonPath('points_deducted', 0)->assertJsonPath('total_points', 50);
        $this->postStep('reject', $body)->assertOk()->assertJsonPath('transaction_id', $first->json('transaction_id'));
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('transactions', ['item_id' => $this->item->id,
            'ai_detected_type' => 'plastic', 'ai_confidence' => 0.9123, 'image_path' => $this->imagePath, 'points_earned' => 0]);
        $this->assertSame('rejected', $this->item->fresh()->status);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertCount(1, Http::recorded(fn ($r) => $r->url() === 'http://machine.test/sort'));
        $this->postStep('weigh')->assertStatus(409);
    }

    public function test_existing_item_can_classify_and_quote_in_grace_only(): void
    {
        $this->session->update(['status' => 'completed', 'ended_at' => now()]);
        $this->postStep('classify')->assertOk()->assertJsonPath('accepted', true);
        $this->postStep('weigh')->assertOk()->assertJsonPath('quoted_points', 5);
        $this->travel(RecyclingSession::IN_FLIGHT_GRACE_SECONDS + 1)->seconds();
        $this->postStep('weigh')->assertNotFound();
    }
}
