<?php

namespace Tests\Feature\Security;

use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use App\Services\CompactorSettingsService;
use App\Services\DepositVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DepositVerificationTest extends TestCase
{
    use RefreshDatabase;

    private RecyclingSession $session;
    private SessionItem $item;
    private int $transactionLevel;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rvm.machine_auth_enforce' => false, 'services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        Http::fake(['http://unused.test' => Http::response([])]);
        $user = User::create(['name' => 'Deposit member', 'email' => 'deposit@test.local', 'total_points' => 50]);
        $machine = RvmMachine::create(['machine_code' => 'DEPOSIT', 'name' => 'Deposit kiosk',
            'location_name' => 'Lobby', 'machine_type' => 'rvm', 'status' => 'active']);
        $machine->forceFill(['api_key_hash' => hash('sha256', 'deposit-key')])->save();
        $this->session = RecyclingSession::create(['session_code' => 'DEPOSIT-SESSION',
            'machine_id' => $machine->id, 'user_id' => $user->id, 'status' => 'active', 'started_at' => now()]);
        $this->item = $this->session->items()->create(['machine_id' => $machine->id, 'user_id' => $user->id,
            'status' => 'classified', 'material' => 'plastic', 'confidence' => 0.95, 'is_mock' => false,
            'quoted_points' => 5]);
        $this->withHeader('X-Machine-Key', 'deposit-key');
        $this->transactionLevel = DB::transactionLevel();
        app(CompactorSettingsService::class)->save(['plastic' => 2, 'aluminum' => 4]);
    }

    private function deposit(array $extra = [])
    {
        return $this->postJson('/api/hardware/deposit', $extra + [
            'session_code' => $this->session->session_code, 'item_id' => $this->item->id,
            'material' => 'aluminum', 'allow_flush' => false,
        ]);
    }

    private function pendingItem(): void
    {
        $this->item->update(['status' => 'deposit_pending', 'deposit_reserved_at' => now(), 'deposit_job_id' => 'j1']);
    }

    private function jobResponse(?string $status, array $extra = []): void
    {
        Http::fake(['http://machine.test/state*' => function ($request) use ($status, $extra) {
            $this->assertSame($this->transactionLevel, DB::transactionLevel());
            $this->assertSame('j1', $request['job']);
            return Http::response($extra + ['profile' => '2bin', 'job' => ['id' => 'j1', 'status' => $status]], 200);
        }]);
    }

    public function test_deposit_reserves_item_before_calling_machine(): void
    {
        Http::fake(['http://machine.test/deposit' => function ($request) {
            $this->assertSame($this->transactionLevel, DB::transactionLevel(), 'No HTTP in retried DB closure');
            $item = $this->item->fresh();
            $this->assertSame('deposit_pending', $item->status);
            $this->assertNotNull($item->deposit_reserved_at);
            $this->assertNull($item->deposit_job_id);
            $this->assertSame(['material' => 'plastic', 'allow_flush' => false, 'capacity' => 2], $request->data());
            return Http::response(['accepted' => true, 'job_id' => 'j1', 'will_flush' => false, 'eta_seconds' => 6]);
        }]);
        $this->deposit()->assertOk()->assertJsonPath('item_id', $this->item->id)->assertJsonPath('job_id', 'j1');
        $this->assertDatabaseHas('session_items', ['id' => $this->item->id, 'status' => 'deposit_pending', 'deposit_job_id' => 'j1']);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(50, $this->session->user->fresh()->total_points);
    }

    public function test_deposit_timeout_marks_needs_check_and_blocks_resubmit(): void
    {
        $attempts = 0;
        Http::fake(['http://machine.test/deposit' => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('timeout');
        }]);
        $this->deposit()->assertStatus(503)->assertJsonPath('status', 'needs_check');
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->assertNotNull($this->item->fresh()->deposit_reserved_at);
        $this->deposit()->assertStatus(409)->assertJsonPath('code', 'deposit_already_started');
        // Laravel records response pairs only; a throwing fake has no pair.
        $this->assertSame(1, $attempts);
    }

    public function test_second_deposit_for_same_item_is_refused_without_http_call(): void
    {
        Http::fake(['http://machine.test/deposit' => Http::response(['accepted' => true, 'job_id' => 'j1'])]);
        $this->deposit()->assertOk();
        $this->deposit()->assertStatus(409)->assertJsonPath('code', 'deposit_already_started');
        Http::assertSentCount(1);
    }

    public function test_overlapping_deposit_sees_reservation_before_first_response(): void
    {
        Http::fake(['http://machine.test/deposit' => function () {
            $this->deposit()->assertStatus(409)->assertJsonPath('code', 'deposit_already_started');
            return Http::response(['accepted' => true, 'job_id' => 'j1']);
        }]);
        $this->deposit()->assertOk();
        Http::assertSentCount(1);
    }

    public function test_complete_during_deposit_stays_pending_then_bound_drop_credits_once(): void
    {
        Sanctum::actingAs($this->session->user);
        $payload = ['session_code' => $this->session->session_code, 'item_id' => $this->item->id];
        $during = null;
        Http::fake(function ($request) use ($payload, &$during) {
            if (str_ends_with($request->url(), '/deposit')) {
                $during = $this->postJson('/api/transactions/complete', $payload);
                return Http::response(['accepted' => true, 'job_id' => 'j1']);
            }
            return Http::response(['profile' => '2bin', 'job' => ['id' => 'j1', 'status' => 'dropped']]);
        });
        $deposit = $this->deposit();
        $during->assertStatus(409)->assertJsonPath('code', 'deposit_pending');
        $deposit->assertOk();
        $this->deposit()->assertStatus(409)->assertJsonPath('code', 'deposit_already_started');
        $this->postJson('/api/transactions/complete', $payload)->assertOk()->assertJsonPath('credited_points', 5);
        $this->postJson('/api/transactions/complete', $payload)->assertOk()->assertJsonPath('credited_points', 5);
        $this->assertSame(55, $this->session->user->fresh()->total_points);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        Http::assertSentCount(2);
    }

    public function test_late_deposit_response_keeps_job_evidence_without_reopening_needs_check(): void
    {
        Http::fake(['http://machine.test/deposit' => function () {
            $this->item->update(['status' => 'needs_check']);
            return Http::response(['accepted' => true, 'job_id' => 'j1']);
        }]);
        $this->deposit()->assertStatus(503)->assertJsonPath('status', 'needs_check');
        $this->assertSame('j1', $this->item->fresh()->deposit_job_id);
        $this->deposit()->assertStatus(409);
        Http::assertSentCount(1);
    }

    /** @dataProvider uncertainDeposits */
    public function test_ambiguous_deposit_response_requires_staff_review(array $body, int $status): void
    {
        Http::fake(['http://machine.test/deposit' => Http::response($body, $status)]);
        $this->deposit()->assertStatus(503)->assertJsonPath('status', 'needs_check');
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->deposit()->assertStatus(409);
        Http::assertSentCount(1);
    }

    public static function uncertainDeposits(): array
    {
        return [
            'missing-job' => [['accepted' => true], 200], 'empty-job' => [['accepted' => true, 'job_id' => ''], 200],
            'invalid-job' => [['accepted' => true, 'job_id' => ['j1']], 200],
            'refused' => [['accepted' => false, 'reason' => 'fault'], 200],
            'bad-status' => [['accepted' => true, 'job_id' => 'j1'], 500],
            'unauthorized' => [[], 401], 'missing-acceptance' => [['job_id' => 'j1'], 200],
        ];
    }

    /** @dataProvider missingIdentity */
    public function test_partial_session_identity_cannot_fall_back_to_bench_proxy(array $payload): void
    {
        $this->postJson('/api/hardware/deposit', $payload + ['material' => 'plastic', 'allow_flush' => false])->assertStatus(422);
        Http::assertNothingSent();
    }

    public static function missingIdentity(): array
    {
        return [[['session_code' => 'DEPOSIT-SESSION']], [['item_id' => 1]], [['session_code' => null]]];
    }

    public function test_session_deposit_requires_matching_machine_key_even_when_enforcement_is_off(): void
    {
        foreach (['', 'wrong-key'] as $key) {
            $this->withHeader('X-Machine-Key', $key)->deposit()->assertStatus(403)->assertJsonPath('code', 'machine_key_required');
        }
        $this->assertSame('classified', $this->item->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_item_of_another_session_is_refused(): void
    {
        $other = RecyclingSession::create(['session_code' => 'OTHER-DEPOSIT', 'machine_id' => $this->session->machine_id,
            'user_id' => $this->session->user_id, 'status' => 'active', 'started_at' => now()]);
        $this->deposit(['session_code' => $other->session_code])->assertStatus(404);
        $this->assertSame('classified', $this->item->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_guest_deposit_uses_same_reservation_without_bearer_auth(): void
    {
        $guest = User::guest();
        $this->session->update(['user_id' => $guest->id]);
        $this->item->update(['user_id' => $guest->id]);
        Http::fake(['http://machine.test/deposit' => Http::response(['accepted' => true, 'job_id' => 'guest-job'])]);
        $this->deposit()->assertOk()->assertJsonPath('item_id', $this->item->id);
        $this->assertSame('guest-job', $this->item->fresh()->deposit_job_id);
    }

    public function test_demo_deposit_never_calls_machine_or_claims_drop(): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        $this->withHeader('X-Machine-Key', '')->deposit()->assertOk()->assertJsonPath('simulated', true);
        $this->assertSame('classified', $this->item->fresh()->status);
        $this->assertNull($this->item->fresh()->deposit_reserved_at);
        Http::assertNothingSent();
    }

    /** @dataProvider invalidItems */
    public function test_untrusted_or_unready_item_never_moves_hardware(array $attributes): void
    {
        $this->item->update($attributes);
        $this->deposit()->assertStatus(409);
        Http::assertNothingSent();
    }

    public static function invalidItems(): array
    {
        return [[['status' => 'captured']], [['status' => 'rejected']], [['is_mock' => true]], [['material' => 'glass']]];
    }

    public function test_existing_item_can_deposit_in_grace_but_not_after_grace(): void
    {
        $this->session->update(['status' => 'completed', 'ended_at' => now()->subSeconds(1)]);
        Http::fake(['http://machine.test/deposit' => Http::response(['accepted' => true, 'job_id' => 'j1'])]);
        $this->deposit()->assertOk();
        $this->session->update(['ended_at' => now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS + 1)]);
        $this->deposit()->assertStatus(404);
        Http::assertSentCount(1);
    }

    public function test_dropped_job_marks_item_dropped(): void
    {
        $this->pendingItem();
        $this->jobResponse('dropped');
        $this->assertSame('dropped', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('dropped', $this->item->fresh()->status);
        $this->assertNotNull($this->item->fresh()->dropped_at);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_browser_poll_persists_drop_before_abandonment_and_machine_restart(): void
    {
        $this->pendingItem();
        $this->jobResponse('dropped');
        $this->getJson('/api/hardware/state?job=j1')->assertOk();
        $this->assertSame('dropped', $this->item->fresh()->status);
        $this->assertNotNull($this->item->fresh()->dropped_at);
        Http::assertSentCount(1);
        Http::fake(['http://machine.test/state*' => Http::response(['job' => null])]);
        Sanctum::actingAs($this->session->user);
        $this->postJson('/api/transactions/complete', ['session_code' => $this->session->session_code,
            'item_id' => $this->item->id])->assertOk()->assertJsonPath('credited_points', 5);
        Http::assertNothingSent();
    }

    public function test_poll_without_matching_machine_cannot_persist_job_evidence(): void
    {
        $this->pendingItem();
        $this->jobResponse('dropped');
        $this->withHeader('X-Machine-Key', '')->getJson('/api/hardware/state?job=j1')->assertOk();
        $this->assertSame('deposit_pending', $this->item->fresh()->status);
    }

    public function test_review_reconciliation_preserves_recent_binding_and_verified_stale_drop(): void
    {
        $this->pendingItem();
        $admin = User::create(['name' => 'Operator', 'role' => 'admin', 'is_verified' => true]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/session-items')->assertOk()->assertJsonCount(0, 'items.data');
        Http::assertNothingSent();
        $this->item->update(['deposit_reserved_at' => now()->subMinutes(3)]);
        $this->jobResponse('dropped');
        $this->getJson('/api/hardware/state?job=j1')->assertOk();
        $this->getJson('/api/admin/session-items')->assertOk()->assertJsonCount(0, 'items.data');
        $this->assertSame('dropped', $this->item->fresh()->status);
    }

    public function test_verified_drop_left_uncredited_after_grace_reaches_review(): void
    {
        // Poll saved the drop, the kiosk closed before complete, the member ended the session.
        $this->item->update(['status' => 'dropped', 'deposit_reserved_at' => now()->subMinutes(5),
            'deposit_job_id' => 'j1', 'dropped_at' => now()->subMinutes(5)]);
        $this->session->update(['status' => 'completed', 'ended_at' => now()->subSeconds(30)]);
        $admin = User::create(['name' => 'Operator', 'role' => 'admin', 'is_verified' => true]);
        Sanctum::actingAs($admin);
        // Still inside the completion grace: the kiosk may yet complete it.
        $this->getJson('/api/admin/session-items')->assertOk()->assertJsonCount(0, 'items.data');
        $this->assertSame('dropped', $this->item->fresh()->status);

        $this->session->update(['ended_at' => now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS + 1)]);
        $this->getJson('/api/admin/session-items?status=needs_check')->assertOk()
            ->assertJsonPath('items.data.0.id', $this->item->id);
        $fresh = $this->item->fresh();
        $this->assertSame('needs_check', $fresh->status);
        $this->assertNotNull($fresh->dropped_at);
        $this->assertSame('j1', $fresh->deposit_job_id);
        $this->assertDatabaseCount('transactions', 0);
        Http::assertNothingSent();
    }

    public function test_verified_drop_in_active_session_stays_for_complete(): void
    {
        $this->item->update(['status' => 'dropped', 'deposit_reserved_at' => now()->subMinutes(5),
            'deposit_job_id' => 'j1', 'dropped_at' => now()->subMinutes(5)]);
        $admin = User::create(['name' => 'Operator', 'role' => 'admin', 'is_verified' => true]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/session-items')->assertOk()->assertJsonCount(0, 'items.data');
        $this->assertSame('dropped', $this->item->fresh()->status);
    }

    public function test_stale_running_job_reaches_review_without_resubmit(): void
    {
        $this->pendingItem();
        $this->item->update(['deposit_reserved_at' => now()->subMinutes(3)]);
        $this->jobResponse('running');
        app(DepositVerifier::class)->reconcileStale();
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->deposit()->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_poll_preserves_verified_drop_evidence_after_stale_item_enters_review(): void
    {
        $this->pendingItem();
        $this->item->update(['status' => 'needs_check']);
        $this->jobResponse('dropped');
        $this->getJson('/api/hardware/state?job=j1')->assertOk();
        $this->assertNotNull($this->item->fresh()->dropped_at);
        // Review stays with the operator; this poll cannot silently reopen it.
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
    }

    /** @dataProvider abandonedJobs */
    public function test_abandoned_stale_reservation_reaches_admin_review_without_movement(?string $jobId): void
    {
        $this->pendingItem();
        $this->item->update(['deposit_reserved_at' => now()->subMinutes(3), 'deposit_job_id' => $jobId]);
        // A restarted machine no longer knows its memory-only job.
        Http::fake(['http://machine.test/state*' => Http::response(['profile' => '2bin', 'job' => null])]);
        $admin = User::create(['name' => 'Operator', 'role' => 'admin', 'is_verified' => true]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/session-items?status=needs_check')->assertOk()
            ->assertJsonPath('items.data.0.id', $this->item->id);
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->deposit()->assertStatus(409);
        Http::assertNothingSent();
        $this->assertDatabaseCount('transactions', 0);
    }

    public static function abandonedJobs(): array
    {
        return [[null], ['j1']];
    }

    public function test_running_job_stays_pending(): void
    {
        $this->pendingItem();
        $this->jobResponse('running');
        $this->assertSame('pending', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('deposit_pending', $this->item->fresh()->status);
        $this->assertNull($this->item->fresh()->dropped_at);
    }

    public function test_queued_job_stays_pending(): void
    {
        $this->pendingItem();
        $this->jobResponse('queued');
        $this->assertSame('pending', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('deposit_pending', $this->item->fresh()->status);
    }

    /** @dataProvider unknownJobs */
    public function test_failed_or_unknown_job_marks_needs_check(?string $status, array $extra): void
    {
        $this->pendingItem();
        $this->jobResponse($status, $extra);
        $this->assertSame('needs_check', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('needs_check', $this->item->fresh()->status);
        $this->assertNull($this->item->fresh()->dropped_at);
    }

    public static function unknownJobs(): array
    {
        return [['failed', []], ['unknown', []], [null, ['job' => null]],
            ['dropped', ['job' => ['id' => 'other-job', 'status' => 'dropped']]]];
    }

    public function test_verification_timeout_marks_needs_check(): void
    {
        $this->pendingItem();
        Http::fake(['http://machine.test/state*' => fn () => throw new ConnectionException('timeout')]);
        $this->assertSame('needs_check', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('needs_check', $this->item->fresh()->status);
    }

    public function test_flap_fault_after_drop_still_counts_as_dropped(): void
    {
        $this->pendingItem();
        $this->jobResponse('dropped', ['fault' => ['reason' => 'flap did not close', 'job' => 'deposit']]);
        $this->assertSame('dropped', app(DepositVerifier::class)->verify($this->item));
        $this->assertNotNull($this->item->fresh()->dropped_at);
    }

    public function test_stored_drop_is_returned_without_machine_even_with_stale_model(): void
    {
        $this->pendingItem();
        $stale = $this->item->fresh();
        $this->item->update(['status' => 'dropped', 'dropped_at' => now()]);
        $this->assertSame('dropped', app(DepositVerifier::class)->verify($stale));
        Http::assertNothingSent();
    }

    public function test_stored_credit_never_rechecks_evicted_job(): void
    {
        $this->pendingItem();
        $stale = $this->item->fresh();
        $this->item->update(['status' => 'credited', 'dropped_at' => now(), 'credited_points' => 5, 'credited_at' => now()]);
        $this->assertSame('credited', app(DepositVerifier::class)->verify($stale));
        Http::assertNothingSent();
    }

    public function test_pending_item_without_bound_job_needs_check_without_machine(): void
    {
        $this->pendingItem();
        $this->item->update(['deposit_job_id' => null, 'deposit_reserved_at' => now()->subMinutes(3)]);
        $this->assertSame('needs_check', app(DepositVerifier::class)->verify($this->item));
        $this->assertSame('needs_check', $this->item->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_late_unknown_response_cannot_overwrite_persisted_drop(): void
    {
        $this->pendingItem();
        Http::fake(['http://machine.test/state*' => function () {
            $this->item->update(['status' => 'dropped', 'dropped_at' => now()]);
            return Http::response(['job' => ['id' => 'j1', 'status' => 'unknown']]);
        }]);
        $this->assertSame('dropped', app(DepositVerifier::class)->verify($this->item));
        $this->assertNotNull($this->item->fresh()->dropped_at);
    }

    /** @dataProvider locales */
    public function test_duplicate_deposit_has_localized_recovery_copy(string $locale): void
    {
        $this->pendingItem();
        $response = $this->withHeader('X-App-Locale', $locale)->deposit()->assertStatus(409);
        $message = $response->json('message');
        $this->assertIsString($message);
        $this->assertNotSame('messages.deposit_already_started', $message);
        $this->assertSame(trans('messages.deposit_already_started', [], $locale), $message);
    }

    public static function locales(): array
    {
        return [['en'], ['my'], ['id']];
    }
}
