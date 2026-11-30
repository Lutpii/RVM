<?php

namespace Tests\Feature;

use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionCompleteAtomicityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private RecyclingSession $session;
    private SessionItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        Http::fake(['http://machine.test/state' => Http::response([], 404),
            'http://machine.test/sort' => Http::response(['success' => true])]);

        $this->user = User::create([
            'name' => 'User', 'email' => 'user@test.local', 'phone' => '0123456789',
            'password_hash' => bcrypt('password'), 'role' => 'user',
            'is_verified' => 1, 'total_points' => 0,
        ]);
        $machine = RvmMachine::create([
            'machine_code' => 'RVM-' . uniqid(), 'name' => 'M1',
            'location_name' => 'Test Lobby', 'status' => 'active',
        ]);
        $machine->forceFill(['api_key_hash' => hash('sha256', 'atomic-key')])->save();
        $this->withHeader('X-Machine-Key', 'atomic-key');
        $this->session = RecyclingSession::create([
            'session_code' => 'SESS-' . uniqid(), 'user_id' => $this->user->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 0,
        ]);
        $this->item = $this->session->items()->create(['machine_id' => $machine->id,
            'user_id' => $this->user->id, 'status' => SessionItem::CLASSIFIED,
            'material' => 'plastic', 'confidence' => 0.9, 'quoted_points' => 5]);
        Sanctum::actingAs($this->user, ['*']);
    }

    private function payload(array $o = []): array
    {
        return array_merge([
            'session_code' => $this->session->session_code,
            'item_id' => $this->item->id,
            'ai_detected_type' => 'plastic',
            'ai_confidence' => 0.9,
        ], $o);
    }

    public function test_unknown_stored_material_is_rejected_before_any_write(): void
    {
        $this->item->update(['material' => 'unknown']);
        $this->postJson('/api/transactions/complete', $this->payload())->assertStatus(409);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, (int) $this->user->fresh()->total_points);
        $this->assertSame(SessionItem::CLASSIFIED, $this->item->fresh()->status);
        $this->assertSame(0, (int) $this->session->fresh()->total_items);
        $this->assertSame(0, (int) $this->session->fresh()->points_earned);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/sort'));
    }

    public function test_db_failure_mid_complete_leaves_no_partial_rows(): void
    {
        $events = PointsHistory::getEventDispatcher();
        PointsHistory::setEventDispatcher(clone $events);
        PointsHistory::creating(function () {
            throw new \RuntimeException('simulated failure');
        });
        try {
            $this->postJson('/api/transactions/complete', $this->payload())->assertStatus(500);
        } finally {
            PointsHistory::setEventDispatcher($events);
        }

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, (int) $this->user->fresh()->total_points);
        $this->assertSame(SessionItem::CLASSIFIED, $this->item->fresh()->status);
        $this->assertSame(0, (int) $this->session->fresh()->total_items);
        $this->assertSame(0, (int) $this->session->fresh()->points_earned);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/sort'));
    }

    public function test_valid_complete_credits_once_and_second_call_replays(): void
    {
        $this->postJson('/api/transactions/complete', $this->payload())
            ->assertOk()
            ->assertJsonPath('points_earned', 5);
        $this->postJson('/api/transactions/complete', $this->payload())->assertOk()->assertJsonPath('points_earned', 5);

        $this->assertSame(5, (int) $this->user->fresh()->total_points);
        $this->assertSame(1, PointsHistory::count());
        $this->assertSame(1, Transaction::count());
    }

    public function test_retry_with_same_key_returns_original_and_credits_once(): void
    {
        $first = $this->postJson('/api/transactions/complete', $this->payload(['idempotency_key' => 'k1']))->assertOk();
        // The durable item receipt, rather than the caller's key, defines replay.
        $again = $this->postJson('/api/transactions/complete', $this->payload(['idempotency_key' => 'k1']))->assertOk();

        $this->assertSame($first->json('transaction_id'), $again->json('transaction_id'));
        $this->assertSame(5, $again->json('points_earned'));
        $this->assertSame(5, (int) $this->user->fresh()->total_points);
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, PointsHistory::count());
    }

    public function test_same_key_in_another_users_session_does_not_replay(): void
    {
        $this->postJson('/api/transactions/complete', $this->payload(['idempotency_key' => 'k1']))->assertOk();
        $aTx = Transaction::first();

        $userB = User::create([
            'name' => 'B', 'email' => 'b@test.local', 'phone' => '0199999999',
            'password_hash' => bcrypt('password'), 'role' => 'user', 'is_verified' => 1, 'total_points' => 0,
        ]);
        $sessionB = RecyclingSession::create([
            'session_code' => 'SESS-B-' . uniqid(), 'user_id' => $userB->id,
            'machine_id' => $this->session->machine_id, 'status' => 'active', 'start_points' => 0,
        ]);
        $itemB = $sessionB->items()->create(['machine_id' => $sessionB->machine_id,
            'user_id' => $userB->id, 'status' => SessionItem::CLASSIFIED,
            'material' => 'aluminum', 'confidence' => 0.9, 'quoted_points' => 7]);
        Sanctum::actingAs($userB, ['*']);

        $res = $this->postJson('/api/transactions/complete', [
            'session_code' => $sessionB->session_code, 'item_id' => $itemB->id,
            'ai_detected_type' => 'aluminum', 'idempotency_key' => 'k1',
        ])->assertOk();

        $res->assertJsonMissingPath('replayed');
        $this->assertNotSame($aTx->id, $res->json('transaction_id'));
        $this->assertSame(7, (int) $userB->fresh()->total_points);
        $this->assertSame(5, (int) $this->user->fresh()->total_points);
        $this->assertSame(2, Transaction::count());
    }

    public function test_complete_without_idempotency_key_replays_by_item(): void
    {
        $this->postJson('/api/transactions/complete', $this->payload())->assertOk()->assertJsonMissingPath('replayed');
        $this->postJson('/api/transactions/complete', $this->payload())->assertOk()->assertJsonPath('points_earned', 5);
    }

    public function test_idempotency_key_is_length_limited(): void
    {
        $this->postJson('/api/transactions/complete', $this->payload(['idempotency_key' => str_repeat('x', 65)]))->assertStatus(422);
    }
}
