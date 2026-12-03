<?php

namespace Tests\Feature\Security;

use App\Models\DetectionLog;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use App\Services\RewardConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GuestScopeTest extends TestCase
{
    use RefreshDatabase;

    private array $captures = [];
    private bool $twoBin = false;
    private bool $refuseHttp = false;

    protected function tearDown(): void
    {
        foreach ($this->captures as $path) {
            if ($path) Storage::disk('public')->delete($path);
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringStartsWith('rvm_db_test', DB::connection()->getDatabaseName());
        config(['rvm.machine_auth_enforce' => false, 'services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->assertFalse($this->refuseHttp, 'Credited retry must not call hardware');
            // RefreshDatabase holds one outer test transaction; no inner HTTP.
            $this->assertSame(1, DB::transactionLevel());
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/capture' => Http::response('server-image'),
                '/classify' => Http::response(['material' => 'plastic', 'confidence' => 0.93, 'mock' => false]),
                '/state' => isset($request['job'])
                    ? Http::response(['profile' => '2bin', 'job' => ['id' => $request['job'], 'status' => 'dropped']])
                    : ($this->twoBin ? Http::response(['profile' => '2bin']) : Http::response([], 404)),
                '/deposit' => Http::response(['accepted' => true, 'job_id' => 'guest-job']),
                '/sort' => Http::response(['success' => true]),
                default => throw new \RuntimeException('Unexpected machine request'),
            };
        });
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 5, 'glass' => 5, 'paper' => 5]);
    }

    private function machine(string $key = 'guest-key', bool $demo = false): RvmMachine
    {
        $m = RvmMachine::create(['machine_code' => uniqid('GUEST-'), 'name' => 'Guest kiosk',
            'status' => 'active', 'is_demo' => $demo]);
        $m->forceFill(['api_key_hash' => hash('sha256', $key)])->save();
        return $m;
    }

    private function guestSession(RvmMachine $m): RecyclingSession
    {
        return RecyclingSession::create(['session_code' => uniqid('GUEST-'), 'user_id' => User::guest()->id,
            'machine_id' => $m->id, 'status' => 'active', 'started_at' => now(), 'start_points' => 0]);
    }

    private function item(RecyclingSession $s, array $extra = []): SessionItem
    {
        return $s->items()->create($extra + ['machine_id' => $s->machine_id, 'user_id' => $s->user_id,
            'status' => SessionItem::CLASSIFIED, 'material' => 'plastic', 'confidence' => 0.93,
            'is_mock' => false, 'quoted_points' => 5]);
    }

    public function test_guest_session_is_bound_to_authenticated_machine(): void
    {
        $a = $this->machine();
        $b = $this->machine('other-key');
        $this->postJson('/api/hardware/session/start', ['machine_id' => $a->id])->assertForbidden();
        $this->withHeader('X-Machine-Key', 'guest-key');
        $this->postJson('/api/hardware/session/start', ['machine_id' => $b->id])->assertForbidden();
        $code = $this->postJson('/api/hardware/session/start', ['machine_id' => $a->id])
            ->assertOk()->json('session_code');
        $this->assertDatabaseHas('recycling_sessions', ['session_code' => $code,
            'machine_id' => $a->id, 'user_id' => User::guest()->id, 'is_demo' => false]);
        $this->assertDatabaseCount('recycling_sessions', 1);
    }

    public function test_machine_cannot_complete_another_machines_guest_session(): void
    {
        $this->machine();
        $s = $this->guestSession($this->machine('other-key'));
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        $this->postJson('/api/hardware/session/complete', ['session_code' => $s->session_code,
            'item_id' => $item->id, 'ai_detected_type' => 'plastic'])->assertNotFound();
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(SessionItem::CLASSIFIED, $item->fresh()->status);
    }

    public function test_guest_complete_ignores_client_material(): void
    {
        $s = $this->guestSession($this->machine());
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        $payload = ['session_code' => $s->session_code, 'item_id' => $item->id,
            'ai_detected_type' => 'aluminum', 'material_selected' => 'reject', 'points' => 9000];
        $receipt = $this->postJson('/api/hardware/session/complete', $payload)->assertOk()
            ->assertJsonPath('credited_points', 5)->assertJsonPath('material', 'plastic');
        $this->postJson('/api/hardware/session/complete', $payload)->assertOk()->assertExactJson($receipt->json());
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(5, User::guest()->total_points);
    }

    public function test_demo_guest_credits_zero_without_hardware(): void
    {
        config(['rvm.machine_auth_enforce' => true]);
        $m = $this->machine('demo-key', true);
        $code = $this->postJson('/api/hardware/session/start', ['machine_id' => $m->id])
            ->assertOk()->json('session_code');
        $id = $this->postJson('/api/hardware/capture', ['session_code' => $code])
            ->assertOk()->json('item_id');
        $payload = ['session_code' => $code, 'item_id' => $id, 'demo_material' => 'plastic'];
        $this->postJson('/api/hardware/classify', $payload)->assertOk();
        $item = SessionItem::findOrFail($id);
        $this->assertSame(SessionItem::CLASSIFIED, $item->status);
        $this->postJson('/api/hardware/session/complete', $payload)->assertOk()
            ->assertJsonMissingPath('weight_grams')->assertJsonMissingPath('weight')->assertJsonPath('credited_points', 0)->assertJsonPath('simulated_points', 5);
        $this->postJson('/api/hardware/session/end', ['session_code' => $code])->assertOk();
        $this->assertSame(0, User::guest()->total_points);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseHas('transactions', ['item_id' => $id, 'points_earned' => 0, 'is_demo' => true, 'weight_grams' => 0]);
        Http::assertNothingSent();
    }

    public function test_guest_capture_and_classify_bind_server_evidence_and_log(): void
    {
        $s = $this->guestSession($this->machine());
        $this->withHeader('X-Machine-Key', 'guest-key');
        $capture = $this->postJson('/api/hardware/capture', ['session_code' => $s->session_code])->assertOk();
        $this->captures[] = $capture->json('image_path');
        $payload = ['session_code' => $s->session_code, 'item_id' => $capture->json('item_id'),
            'image_path' => 'captures/forged.jpg', 'ai_detected_type' => 'aluminum'];
        $this->postJson('/api/hardware/classify', $payload)->assertOk()->assertJsonPath('material', 'plastic');
        $this->postJson('/api/hardware/classify', $payload)->assertOk();
        $this->assertDatabaseHas('session_items', ['id' => $payload['item_id'], 'session_id' => $s->id,
            'image_path' => $capture->json('image_path'), 'material' => 'plastic']);
        $log = DetectionLog::sole();
        $this->assertTrue((bool) $log->is_guest);
        $this->assertSame($s->id, $log->session_id);
        $this->assertSame($s->machine_id, $log->machine_id);
        $this->postJson('/api/hardware/session/complete', $payload)->assertOk()->assertJsonPath('credited_points', 5);
    }

    public function test_guest_transactions_still_count_in_admin_stats(): void
    {
        $s = $this->guestSession($this->machine());
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        $this->postJson('/api/hardware/session/complete', ['session_code' => $s->session_code,
            'item_id' => $item->id])->assertOk();
        Sanctum::actingAs(User::create(['name' => 'Admin', 'email' => 'guest-admin@test.local',
            'role' => 'admin', 'is_verified' => true]));
        $this->getJson('/api/admin/stats?data=real')->assertOk()->assertJsonPath('stats.total_transactions', 1);
    }

    public function test_guest_end_and_item_steps_refuse_other_machine_sessions(): void
    {
        $this->machine();
        $s = $this->guestSession($this->machine('other-key'));
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        foreach (['capture', 'classify', 'session/end'] as $route) {
            $this->postJson('/api/hardware/' . $route, ['session_code' => $s->session_code,
                'item_id' => $item->id])->assertNotFound();
        }
        $this->assertSame('active', $s->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_guest_end_and_item_steps_refuse_member_session_on_own_machine(): void
    {
        $s = $this->guestSession($this->machine());
        $member = User::create(['name' => 'Member', 'email' => 'member@test.local']);
        $s->update(['user_id' => $member->id]);
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        foreach (['capture', 'classify', 'session/complete', 'session/end'] as $route) {
            $this->postJson('/api/hardware/' . $route, ['session_code' => $s->session_code,
                'item_id' => $item->id])->assertNotFound();
        }
        $this->assertSame('active', $s->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
        Http::assertNothingSent();
    }

    public function test_demo_member_deposit_stays_keyless_with_enforcement_enabled(): void
    {
        config(['rvm.machine_auth_enforce' => true]);
        $s = $this->guestSession($this->machine('demo-key', true));
        $member = User::create(['name' => 'Demo member', 'email' => 'demo-member@test.local']);
        $s->update(['user_id' => $member->id]);
        $item = $this->item($s);
        $this->postJson('/api/hardware/deposit', ['session_code' => $s->session_code,
            'item_id' => $item->id, 'allow_flush' => false])->assertOk()->assertJsonPath('simulated', true);
        $this->assertSame(SessionItem::CLASSIFIED, $item->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_guest_complete_requires_item_and_existing_item_can_finish_in_grace(): void
    {
        $s = $this->guestSession($this->machine());
        $item = $this->item($s);
        $this->withHeader('X-Machine-Key', 'guest-key');
        $this->postJson('/api/hardware/session/complete', ['session_code' => $s->session_code,
            'ai_detected_type' => 'aluminum'])->assertUnprocessable();
        $this->postJson('/api/hardware/session/end', ['session_code' => $s->session_code])->assertOk();
        $this->postJson('/api/hardware/capture', ['session_code' => $s->session_code])->assertStatus(400);
        $this->postJson('/api/hardware/session/complete', ['session_code' => $s->session_code,
            'item_id' => $item->id])->assertOk()->assertJsonPath('credited_points', 5);
        $this->assertSame(1, $s->fresh()->total_items);
    }

    public function test_two_bin_guest_cannot_credit_until_drop_is_verified(): void
    {
        $this->twoBin = true;
        $s = $this->guestSession($this->machine());
        $this->withHeader('X-Machine-Key', 'guest-key');
        $capture = $this->postJson('/api/hardware/capture', ['session_code' => $s->session_code])->assertOk();
        $this->captures[] = $capture->json('image_path');
        $payload = ['session_code' => $s->session_code, 'item_id' => $capture->json('item_id')];
        $this->postJson('/api/hardware/classify', $payload)->assertOk()->assertJsonPath('quoted_points', 5);
        $this->postJson('/api/hardware/session/complete', $payload)->assertStatus(409);
        $this->assertDatabaseCount('transactions', 0);
        $this->postJson('/api/hardware/deposit', $payload + ['allow_flush' => false])->assertOk();
        $receipt = $this->postJson('/api/hardware/session/complete', $payload)->assertOk()
            ->assertJsonPath('credited_points', 5);
        $this->refuseHttp = true;
        $this->postJson('/api/hardware/session/complete', $payload)->assertOk()->assertExactJson($receipt->json());
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_rejected_guest_item_returns_explicit_zero_and_is_recorded_once(): void
    {
        $s = $this->guestSession($this->machine());
        $item = $this->item($s, ['status' => SessionItem::REJECTED, 'material' => 'unknown',
            'reject_reason' => 'not_recognised', 'quoted_points' => null]);
        $this->withHeader('X-Machine-Key', 'guest-key');
        $payload = ['session_code' => $s->session_code, 'item_id' => $item->id, 'ai_detected_type' => 'aluminum'];
        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/hardware/session/complete', $payload)->assertOk()
                ->assertJsonPath('success', false)->assertJsonPath('credited_points', 0)
                ->assertJsonPath('simulated_points', 0)->assertJsonPath('carbon_saved', 0);
        }
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertSame(0, User::guest()->total_points);
    }

    public function test_real_guest_steps_require_real_key_even_with_enforcement_off_or_demo_key(): void
    {
        $s = $this->guestSession($this->machine());
        $this->machine('demo-key', true);
        $item = $this->item($s);
        foreach (['', 'demo-key', 'invalid'] as $key) {
            $this->withHeader('X-Machine-Key', $key);
            foreach (['capture', 'classify', 'session/complete', 'session/end'] as $route) {
                $response = $this->postJson('/api/hardware/' . $route,
                    ['session_code' => $s->session_code, 'item_id' => $item->id]);
                $this->assertContains($response->status(), [401, 403, 404]);
            }
        }
        $this->assertSame('active', $s->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
        Http::assertNothingSent();
    }
}
