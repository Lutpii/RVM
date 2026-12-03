<?php

namespace Tests\Feature\Security;

use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CompactorSettingsService;
use App\Services\ItemCreditService;
use App\Services\RewardConfigService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class ItemCreditTest extends TestCase
{
    use \Tests\Feature\Concerns\DrivesDemoKiosk;
    use DatabaseMigrations, EmulatesTidbSnapshot;

    private User $user;
    private RvmMachine $machine;
    private RecyclingSession $session;
    private string $profile = 'legacy';
    private string $jobStatus = 'dropped';
    private array $captures = [];
    private int $httpTransactionLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.url' => 'http://machine.test', 'rvm.machine_auth_enforce' => false]);
        $this->assertStringStartsWith('rvm_db_test', DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->assertSame($this->httpTransactionLevel, DB::transactionLevel(), 'No machine HTTP in a retried DB closure');
            $path = parse_url($request->url(), PHP_URL_PATH);
            return match ($path) {
                '/capture' => Http::response('server-image', 200),
                '/classify' => Http::response(['material' => 'plastic', 'confidence' => 0.9123, 'mock' => false]),
                '/state' => isset($request['job'])
                    ? Http::response(['profile' => '2bin', 'job' => ['id' => $request['job'], 'status' => $this->jobStatus]])
                    : ($this->profile === 'legacy' ? Http::response([], 404)
                        : Http::response(['profile' => $this->profile], $this->profile === 'offline' ? 503 : 200)),
                '/deposit' => Http::response(['job_id' => 'credit-job', 'accepted' => true], 200),
                '/sort' => Http::response(['success' => true]),
                default => throw new \RuntimeException('Unexpected HTTP path'),
            };
        });
        $this->user = User::create(['name' => 'Credit user', 'email' => 'credit@test.local',
            'is_verified' => true, 'total_points' => 50]);
        $this->machine = RvmMachine::create(['machine_code' => 'CREDIT', 'name' => 'Credit kiosk',
            'location_name' => 'Lobby', 'machine_type' => 'rvm', 'status' => 'active']);
        $this->machine->forceFill(['api_key_hash' => hash('sha256', 'credit-key')])->save();
        $this->session = RecyclingSession::create(['session_code' => 'CREDIT-SESSION',
            'machine_id' => $this->machine->id, 'user_id' => $this->user->id,
            'status' => 'active', 'started_at' => now(), 'start_points' => 50]);
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 80, 'glass' => 7, 'paper' => 0]);
        app(CompactorSettingsService::class)->save(['plastic' => 2, 'aluminum' => 2]);
        Sanctum::actingAs($this->user);
        $this->withHeader('X-Machine-Key', 'credit-key');
    }

    protected function tearDown(): void
    {
        foreach ($this->captures as $path) {
            if (is_file(storage_path('app/public/' . $path))) unlink(storage_path('app/public/' . $path));
        }
        parent::tearDown();
    }

    private function item(array $extra = [], ?RecyclingSession $session = null): SessionItem
    {
        $session ??= $this->session;
        return $session->items()->create($extra + ['machine_id' => $session->machine_id,
            'user_id' => $session->user_id, 'status' => SessionItem::CLASSIFIED,
            'material' => 'plastic', 'confidence' => 0.9123, 'is_mock' => false,
            'image_path' => 'captures/server.jpg', 'quoted_points' => 5]);
    }

    private function complete(SessionItem $item, array $extra = [])
    {
        return $this->postJson('/api/transactions/complete', $extra + [
            'session_code' => $this->session->session_code, 'item_id' => $item->id]);
    }

    public function test_real_machine_item_credits_once_end_to_end(): void
    {
        $this->profile = '2bin';
        $capture = $this->postJson('/api/transactions/capture-image', [
            'session_code' => $this->session->session_code])->assertOk();
        $this->captures[] = $capture->json('image_path');
        $payload = ['session_code' => $this->session->session_code, 'item_id' => $capture->json('item_id')];
        $this->postJson('/api/transactions/classify', $payload)->assertOk()->assertJsonPath('accepted', true);
        $this->postJson('/api/transactions/weigh', $payload)->assertOk()->assertJsonPath('quoted_points', 5);
        $this->postJson('/api/hardware/deposit', $payload + ['allow_flush' => false])->assertOk();
        $this->postJson('/api/transactions/complete', $payload)->assertOk()
            ->assertJsonPath('credited_points', 5)->assertJsonPath('status', 'credited')->assertJsonPath('total_points', 55);
        $this->postJson('/api/transactions/complete', $payload)->assertOk()->assertJsonPath('credited_points', 5);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertDatabaseHas('session_items', ['id' => $payload['item_id'], 'status' => 'credited', 'credited_points' => 5]);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/sort'));
    }

    public function test_retry_returns_stored_receipt_without_new_rows(): void
    {
        $item = $this->item();
        $first = $this->complete($item)->assertOk();
        $this->profile = 'offline';
        $this->jobStatus = 'failed';
        $again = $this->complete($item, ['idempotency_key' => 'different-key'])->assertOk();
        $this->assertSame($first->json(), $again->json());
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(55, (int) $this->user->fresh()->total_points);
        Http::assertSentCount(2); // initial profile + one sort; no HTTP on retry
    }

    public function test_concurrent_complete_credits_one_item_once(): void
    {
        $item = $this->item();
        $receipt = $this->afterStaleSnapshot(function ($peer) use ($item) {
            DB::setDefaultConnection('cash_out_peer');
            try {
                app(ItemCreditService::class)->credit($this->session, $item->id, $this->machine);
            } finally {
                DB::setDefaultConnection('mysql');
            }
        }, fn () => app(ItemCreditService::class)->credit($this->session, $item->id, $this->machine));
        $this->assertSame(5, $receipt['credited_points']);
        $this->assertSame(55, $receipt['total_points']);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(55, (int) $this->user->fresh()->total_points);
        Http::assertSentCount(2);
    }

    public function test_client_material_and_points_are_ignored_on_complete(): void
    {
        $item = $this->item();
        $this->complete($item, ['material_selected' => 'aluminum', 'ai_detected_type' => 'banana',
            'ai_confidence' => 1, 'image_path' => '../../forged.jpg', 'points_earned' => 9000,
            'weight_grams' => 9000, 'is_demo' => true])->assertOk()
            ->assertJsonPath('material', 'plastic')->assertJsonPath('credited_points', 5);
        $tx = Transaction::sole();
        $this->assertSame('plastic', $tx->material_selected);
        $this->assertSame('plastic', $tx->ai_detected_type);
        $this->assertEquals(0.9123, $tx->ai_confidence);
        $this->assertSame('captures/server.jpg', $tx->image_path);
        $this->assertSame(0, (int) $tx->weight_grams);
        $this->assertSame(1, (int) $this->session->fresh()->total_items);
        $this->assertSame(5, (int) $this->session->fresh()->points_earned);
    }

    public function test_session_limit_credits_zero_with_message(): void
    {
        $this->complete($this->item())->assertOk()->assertJsonPath('credited_points', 5);
        $this->complete($this->item())->assertOk()->assertJsonPath('credited_points', 5);
        $third = $this->item();
        $first = $this->complete($third)->assertOk()->assertJsonPath('credited_points', 0)
            ->assertJsonPath('limit_reached', true)->assertJsonPath('code', 'session_limit_reached');
        $this->assertStringContainsString('new session', $first->json('message'));
        // Replays keep the saved cap outcome even if settings change.
        app(CompactorSettingsService::class)->save(['plastic' => 10, 'aluminum' => 2]);
        $again = $this->complete($third)->assertOk();
        $this->assertSame($first->json(), $again->json());
        $this->assertSame(60, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('transactions', 3);
        $this->assertDatabaseCount('points_history', 2);
        $this->assertSame(3, (int) $this->session->fresh()->total_items);
        $this->assertSame(10, (int) $this->session->fresh()->points_earned);
        $this->complete($this->item(['material' => 'aluminum', 'quoted_points' => 80]))
            ->assertOk()->assertJsonPath('credited_points', 80)->assertJsonPath('limit_reached', false);
    }

    public function test_cap_boundary_uses_current_rows_after_a_peer_commit(): void
    {
        $this->complete($this->item())->assertOk();
        $second = $this->item();
        $third = $this->item();
        $this->httpTransactionLevel = 1; // the test's outer stale snapshot, not a service transaction
        $receipt = $this->afterStaleSnapshot(function ($peer) use ($second) {
            $this->httpTransactionLevel = 0;
            DB::setDefaultConnection('cash_out_peer');
            try {
                app(ItemCreditService::class)->credit($this->session, $second->id, $this->machine);
            } finally {
                DB::setDefaultConnection('mysql');
                $this->httpTransactionLevel = 1;
            }
        }, fn () => app(ItemCreditService::class)->credit($this->session, $third->id, $this->machine));
        $this->assertSame(0, $receipt['credited_points']);
        $this->assertTrue($receipt['limit_reached']);
    }

    public function test_demo_item_credits_zero_and_returns_simulated_points(): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        // Persisted session flag is authoritative even after a machine flag edit.
        $item = $this->item(['is_mock' => true]);
        $this->onDemoKiosk($this->session);
        $first = $this->complete($item)->assertOk()->assertJsonPath('credited_points', 0)
            ->assertJsonPath('simulated_points', 5)->assertJsonPath('points_earned', 0)
            ->assertJsonPath('total_points', 50)->assertJsonPath('limit_reached', false);
        $this->complete($item)->assertOk()->assertJson($first->json());
        $this->assertSame(50, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseHas('transactions', ['item_id' => $item->id, 'points_earned' => 0, 'is_demo' => true]);
        Http::assertNothingSent();
    }

    public function test_two_bin_item_requires_dropped_deposit(): void
    {
        $this->profile = '2bin';
        $item = $this->item();
        $this->complete($item)->assertStatus(409);
        $item->update(['status' => SessionItem::DEPOSIT_PENDING, 'deposit_job_id' => 'job-1']);
        $this->jobStatus = 'running';
        $this->complete($item)->assertStatus(409)->assertJsonPath('code', 'deposit_pending');
        $this->assertDatabaseCount('transactions', 0);
        $this->jobStatus = 'dropped';
        $this->complete($item)->assertOk()->assertJsonPath('credited_points', 5);
        $this->assertNotNull($item->fresh()->dropped_at);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/sort'));
    }

    public function test_needs_check_item_is_not_credited(): void
    {
        $this->complete($this->item(['status' => SessionItem::NEEDS_CHECK, 'deposit_job_id' => 'job-1']))
            ->assertStatus(409)->assertJsonPath('code', 'deposit_needs_check');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(50, (int) $this->user->fresh()->total_points);
        Http::assertNothingSent();
    }

    public function test_grace_window_only_finishes_existing_item(): void
    {
        $item = $this->item();
        $this->travel(2)->seconds();
        $this->session->update(['status' => 'completed', 'ended_at' => now()]);
        $this->complete($item)->assertOk()->assertJsonPath('credited_points', 5);
        $this->assertSame(55, (int) $this->session->fresh()->end_points);
        $late = $this->item();
        $late->forceFill(['created_at' => now()->addSecond()])->save();
        $this->complete($late)->assertStatus(409);
        $this->postJson('/api/transactions/capture-image', ['session_code' => $this->session->session_code])->assertStatus(400);
        $this->travel(RecyclingSession::IN_FLIGHT_GRACE_SECONDS + 1)->seconds();
        $this->complete($item)->assertStatus(404);
    }

    /** @dataProvider uncreditableItems */
    public function test_untrusted_or_incomplete_item_never_credits(array $extra): void
    {
        $this->complete($this->item($extra))->assertStatus(409);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertSame(50, (int) $this->user->fresh()->total_points);
    }

    public static function uncreditableItems(): array
    {
        return [
            'captured' => [['status' => SessionItem::CAPTURED]],
            'rejected' => [['status' => SessionItem::REJECTED]],
            'expired' => [['status' => SessionItem::EXPIRED]],
            'mock' => [['is_mock' => true]],
            'unknown' => [['material' => 'unknown']],
            'no quote' => [['quoted_points' => null]],
            'negative quote' => [['quoted_points' => -5]],
        ];
    }

    public function test_item_from_another_session_is_refused(): void
    {
        $other = RecyclingSession::create(['session_code' => 'OTHER', 'user_id' => $this->user->id,
            'machine_id' => $this->machine->id, 'status' => 'active']);
        $this->complete($this->item([], $other))->assertStatus(404);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_unavailable_profile_cannot_downgrade_classified_item_to_legacy(): void
    {
        $this->profile = 'offline';
        $this->complete($this->item())->assertStatus(409);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_session_end_during_profile_request_is_rechecked_before_credit(): void
    {
        $item = $this->item();
        Http::fake(['http://machine.test/state' => function () {
            $this->session->update(['status' => 'completed', 'ended_at' => now()->subMinutes(3)]);
            return Http::response([], 404);
        }]);
        $this->complete($item)->assertStatus(404);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_stale_session_and_user_do_not_override_peer_end_or_balance(): void
    {
        $item = $this->item(['status' => SessionItem::DROPPED, 'dropped_at' => now(), 'deposit_job_id' => 'job-1']);
        $receipt = $this->afterStaleSnapshot(function ($peer) {
            $peer->table('users')->where('id', $this->user->id)->update(['total_points' => 20]);
            $peer->table('recycling_sessions')->where('id', $this->session->id)
                ->update(['status' => 'completed', 'ended_at' => now()]);
        }, fn () => app(ItemCreditService::class)->credit($this->session, $item->id, $this->machine));
        $this->assertSame(25, $receipt['total_points']);
        Http::assertNothingSent();
    }

    public function test_end_read_then_peer_credit_cannot_overwrite_newer_receipt_totals(): void
    {
        $item = $this->item(['status' => SessionItem::DROPPED, 'dropped_at' => now(), 'deposit_job_id' => 'end-job']);
        config(['database.connections.cash_out_peer' => config('database.connections.mysql')]);
        $peerCredited = false;
        $locks = [];
        $plainTotalsReads = 0;
        DB::listen(function ($query) use ($item, &$peerCredited, &$locks, &$plainTotalsReads) {
            if ($query->connectionName !== 'mysql') return;
            if (str_contains($query->sql, 'for update')) $locks[] = $query->sql;
            // The vulnerable end has already read its transaction rows. Commit
            // credit before it consumes those rows and writes its stale totals.
            if (!$peerCredited && str_starts_with($query->sql, 'select')
                && str_contains($query->sql, 'from `transactions`') && !str_contains($query->sql, 'for update')
                && ++$plainTotalsReads === 2) {
                $peerCredited = true;
                DB::setDefaultConnection('cash_out_peer');
                try {
                    app(ItemCreditService::class)->credit($this->session, $item->id, $this->machine);
                } finally {
                    DB::setDefaultConnection('mysql');
                }
            }
        });
        $this->postJson('/api/sessions/'.$this->session->session_code.'/end')->assertOk();
        if (!$peerCredited) {
            // Correct locking prevents that interleaving. The pre-existing item
            // may still finish in grace after end releases its user/session locks.
            $this->assertStringContainsString('from `users`', $locks[0] ?? '');
            $this->assertStringContainsString('from `recycling_sessions`', $locks[1] ?? '');
            $this->complete($item)->assertOk();
        }
        $session = $this->session->fresh();
        $this->assertSame(55, (int) $session->end_points);
        $this->assertSame(5, (int) $session->points_earned);
        $this->assertSame(1, (int) $session->total_items);
        $this->assertSame('completed', $session->status);
        DB::disconnect('cash_out_peer');
    }

    public function test_end_uses_current_credit_rows_after_stale_snapshot(): void
    {
        $item = $this->item(['status' => SessionItem::DROPPED, 'dropped_at' => now(), 'deposit_job_id' => 'end-job']);
        $this->afterStaleSnapshot(function ($peer) use ($item) {
            DB::setDefaultConnection('cash_out_peer');
            try {
                app(ItemCreditService::class)->credit($this->session, $item->id, $this->machine);
            } finally {
                DB::setDefaultConnection('mysql');
            }
        }, function () {
            $this->postJson('/api/sessions/'.$this->session->session_code.'/end')->assertOk();
            $session = RecyclingSession::whereKey($this->session->id)->lockForUpdate()->first();
            $this->assertSame(55, (int) $session->end_points);
            $this->assertSame(5, (int) $session->points_earned);
            $this->assertSame(1, (int) $session->total_items);
        });
    }

    public function test_zero_quote_is_saved_without_an_earned_ledger_entry(): void
    {
        $this->complete($this->item(['quoted_points' => 0]))->assertOk()
            ->assertJsonPath('credited_points', 0)->assertJsonPath('limit_reached', false);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_completion_is_weight_free_and_replays_each_items_receipt(): void
    {
        $first = $this->item();
        $second = $this->item();
        Cache::put("rvm:item_weight:{$first->id}", 0);
        Cache::put("rvm:item_weight:{$second->id}", 23);
        $a = $this->complete($first)->assertOk()->assertJsonMissingPath('weight_grams')->json();
        $b = $this->complete($second)->assertOk()->assertJsonMissingPath('weight_grams')->json();
        $this->assertNotSame($a['item_id'], $b['item_id']);
        $this->assertNotSame($a['transaction_id'], $b['transaction_id']);
        foreach ([$a, $b] as $receipt) {
            $this->assertSame(5, $receipt['credited_points']);
            $this->assertSame('plastic', $receipt['material']);
            $this->assertSame(0.012, $receipt['carbon_saved']);
        }
        Cache::flush();
        $this->complete($second)->assertOk()->assertExactJson($b);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('points_history', 2);
        $this->assertSame([0, 0], Transaction::orderBy('id')->pluck('weight_grams')->map(fn ($w) => (int) $w)->all());
        $this->assertSame(1.0, $this->machine->fresh()->plastic_level);
    }

    public function test_lost_weight_cache_does_not_block_or_invent_credit_or_weight(): void
    {
        $item = $this->item();
        $this->complete($item)->assertOk()->assertJsonPath('credited_points', 5)->assertJsonMissingPath('weight_grams');
        $this->complete($item)->assertOk()->assertJsonPath('credited_points', 5)->assertJsonMissingPath('weight_grams');
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(0, (int) Transaction::sole()->weight_grams);
    }

    public function test_quote_is_weight_free_and_does_not_create_a_weight_cache(): void
    {
        $item = $this->item(['quoted_points' => null]);
        $this->postJson('/api/transactions/weigh', ['session_code' => $this->session->session_code,
            'item_id' => $item->id, 'weight_grams' => 9000])->assertOk()
            ->assertJsonPath('quoted_points', 5)->assertJsonMissingPath('weight_grams')->assertJsonMissingPath('weight');
        $this->assertFalse(Cache::has("rvm:item_weight:{$item->id}"));
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_unsupported_simulation_material_is_refused_without_credit(): void
    {
        $this->complete($this->item(['material' => 'glass']))->assertConflict();
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_demo_session_does_not_change_a_machine_that_is_now_real(): void
    {
        $this->session->forceFill(['is_demo' => true])->save();
        $this->onDemoKiosk($this->session);
        $this->complete($this->item(['is_mock' => true]))->assertOk()->assertJsonPath('credited_points', 0);
        $this->assertSame(0.0, $this->machine->fresh()->plastic_level);
    }

    /** @dataProvider locales */
    public function test_limit_and_simulated_copy_exist_in_each_locale(string $locale): void
    {
        $this->withHeader('X-App-Locale', $locale);
        $this->complete($this->item())->assertOk();
        $this->complete($this->item())->assertOk();
        $res = $this->complete($this->item())->assertOk()->assertJsonPath('code', 'session_limit_reached');
        $this->assertNotSame('messages.session_limit_reached', $res->json('message'));
        $this->session->forceFill(['is_demo' => true])->save();
        $this->onDemoKiosk($this->session);
        $res = $this->complete($this->item())->assertOk()->assertJsonPath('simulated_points', 5);
        $this->assertSame(trans('messages.item_simulated', [], $locale), $res->json('message'));
        $this->assertNotSame('messages.item_simulated', $res->json('message'));
    }

    public static function locales(): array
    {
        return [['en'], ['my'], ['id']];
    }
}
