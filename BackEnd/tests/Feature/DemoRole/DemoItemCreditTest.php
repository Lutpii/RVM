<?php

namespace Tests\Feature\DemoRole;

use App\Models\AppSetting;
use App\Models\DemoPointsHistory;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ItemCreditService;
use App\Services\RewardConfigService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CashOut\EmulatesTidbSnapshot;
use Tests\TestCase;

class DemoItemCreditTest extends TestCase
{
    // Peer connections must see committed fixtures, not a test transaction.
    use DatabaseMigrations;
    use EmulatesTidbSnapshot;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['rvm.machine_auth_enforce' => false]);
        Http::preventStrayRequests();
        AppSetting::updateOrCreate(['key' => 'ops'], ['value' => ['paused' => false]]);
        $this->flag(true);
        app(RewardConfigService::class)->save(['plastic' => 5, 'aluminum' => 80, 'glass' => 7, 'paper' => 0]);
    }

    private function flag(bool $enabled): void
    {
        AppSetting::updateOrCreate(['key' => 'demo_role'],
            ['value' => ['enabled' => $enabled, 'allow_user_ids' => [], 'ticks_enabled' => false]]);
    }

    private function owner(string $role): User
    {
        $user = new User(['name' => 'Credit owner', 'email' => Str::uuid() . '@test.local',
            'role' => 'user', 'is_verified' => true, 'total_points' => 20]);
        $user->forceFill(['account_role' => $role, 'demo_total_points' => 7])->save();
        return $user;
    }

    private function machine(bool $demo): RvmMachine
    {
        return RvmMachine::create(['machine_code' => Str::random(12), 'name' => 'Booth',
            'location_name' => 'Lobby', 'machine_type' => 'rvm', 'status' => 'active', 'is_demo' => $demo]);
    }

    private function openSession(User $owner, RvmMachine $machine): RecyclingSession
    {
        return RecyclingSession::create(['session_code' => 'CREDIT-' . Str::random(10), 'user_id' => $owner->id,
            'machine_id' => $machine->id, 'status' => 'active', 'start_points' => 20, 'started_at' => now()]);
    }

    private function item(RecyclingSession $session, array $extra = []): SessionItem
    {
        return $session->items()->create($extra + ['machine_id' => $session->machine_id,
            'user_id' => $session->user_id, 'status' => SessionItem::CLASSIFIED, 'material' => 'plastic',
            'confidence' => 0.91, 'is_mock' => true, 'image_path' => 'captures/x.jpg', 'quoted_points' => 5]);
    }

    private function credit(RecyclingSession $session, SessionItem $item, ?RvmMachine $machine = null): array
    {
        return app(ItemCreditService::class)->credit($session, $item->id, $machine);
    }

    private function refusal(callable $act): array
    {
        try {
            $act();
        } catch (HttpResponseException $e) {
            return [$e->getResponse()->getStatusCode(), $e->getResponse()->getData(true)['code'] ?? null];
        }
        $this->fail('Expected a refusal');
    }

    public function test_demo_member_earns_demo_points_only(): void
    {
        $owner = $this->owner('demo');
        $session = $this->openSession($owner, $this->machine(true));
        $this->assertSame('demo', $session->credit_currency);
        $item = $this->item($session);

        $receipt = $this->credit($session, $item);

        $this->assertSame('demo', $receipt['credit_currency']);
        $this->assertSame(0, $receipt['credited_points']);
        $this->assertSame(5, $receipt['demo_credited_points']);
        $this->assertSame(12, $receipt['demo_total_points']);
        $this->assertSame(20, $receipt['total_points']);
        $owner->refresh();
        $this->assertSame(20, (int) $owner->total_points);
        $this->assertSame(12, (int) $owner->demo_total_points);
        $this->assertSame(0, PointsHistory::count());
        $history = DemoPointsHistory::sole();
        $this->assertSame(['item:' . $item->id, 'session_item', $item->id, 5],
            [$history->event_key, $history->source_kind, $history->source_id, $history->points_change]);
        $tx = Transaction::sole();
        $this->assertSame([0, 5], [(int) $tx->points_earned, $tx->demo_points_earned]);
        $session->refresh();
        $this->assertSame([0, 5, 12], [(int) $session->points_earned, $session->demo_points_earned, $session->demo_end_points]);
    }

    public function test_real_user_on_demo_machine_earns_nothing(): void
    {
        $owner = $this->owner('user');
        $session = $this->openSession($owner, $this->machine(true));
        $this->assertSame('none', $session->credit_currency);

        $receipt = $this->credit($session, $this->item($session));

        $this->assertSame('none', $receipt['credit_currency']);
        $this->assertSame([0, 0, 5], [$receipt['credited_points'], $receipt['demo_credited_points'], $receipt['simulated_points']]);
        $owner->refresh();
        $this->assertSame([20, 7], [(int) $owner->total_points, (int) $owner->demo_total_points]);
        $this->assertSame(0, DemoPointsHistory::count());
        $this->assertSame(0, PointsHistory::count());
        $this->assertSame(0, Transaction::sole()->demo_points_earned);
    }

    public function test_demo_item_credit_is_idempotent_under_replay(): void
    {
        $owner = $this->owner('demo');
        $session = $this->openSession($owner, $this->machine(true));
        $item = $this->item($session);

        $receipt = $this->afterStaleSnapshot(function () use ($session, $item) {
            DB::setDefaultConnection('cash_out_peer');
            try {
                $this->credit($session, $item);
            } finally {
                DB::setDefaultConnection('mysql');
            }
        }, fn () => $this->credit($session, $item));
        $this->assertSame([5, 12], [$receipt['demo_credited_points'], $receipt['demo_total_points']]);

        $again = $this->credit($session, $item);
        $this->assertSame([5, 12], [$again['demo_credited_points'], $again['demo_total_points']]);
        $this->assertSame(1, DemoPointsHistory::count());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(12, (int) $owner->fresh()->demo_total_points);
    }

    public function test_grace_completion_after_role_change_never_credits_real(): void
    {
        // A real session admitted before the owner became demo (peer commits the conversion).
        $owner = $this->owner('user');
        $machine = $this->machine(false);
        $session = $this->openSession($owner, $machine);
        $item = $this->item($session, ['status' => SessionItem::DROPPED, 'is_mock' => false,
            'dropped_at' => now(), 'deposit_job_id' => 'job-1']);
        $session->update(['status' => 'completed', 'ended_at' => now()->addSecond()]);

        $outcome = $this->afterStaleSnapshot(function ($peer) use ($owner) {
            $peer->table('users')->where('id', $owner->id)->update(['account_role' => 'demo']);
        }, fn () => $this->refusal(fn () => $this->credit($session, $item, $machine)));
        $this->assertSame([409, 'deposit_needs_check'], $outcome);

        // The rollback above was the test's outer transaction; replay on the committed state.
        $this->assertSame([409, 'deposit_needs_check'], $this->refusal(fn () => $this->credit($session, $item, $machine)));
        $item->refresh();
        $this->assertSame([SessionItem::NEEDS_CHECK, 'owner_class_changed'], [$item->status, $item->reject_reason]);
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, PointsHistory::count());
        $this->assertSame(0, DemoPointsHistory::count());
        $this->assertSame([20, 7], [(int) $owner->fresh()->total_points, (int) $owner->fresh()->demo_total_points]);

        // The other direction: a demo session whose owner became a normal user earns nothing at all.
        $demoOwner = $this->owner('demo');
        $demoSession = $this->openSession($demoOwner, $this->machine(true));
        $demoItem = $this->item($demoSession);
        DB::table('users')->where('id', $demoOwner->id)->update(['account_role' => 'user']);
        $this->assertSame([409, 'deposit_needs_check'], $this->refusal(fn () => $this->credit($demoSession, $demoItem)));
        $this->assertSame('owner_class_changed', $demoItem->fresh()->reject_reason);
        $this->assertSame([20, 7], [(int) $demoOwner->fresh()->total_points, (int) $demoOwner->fresh()->demo_total_points]);
        $this->assertSame(0, Transaction::count());
    }

    public function test_record_class_must_allow_the_wallet(): void
    {
        // Known demo evidence (DEMO- code) or a quarantine annotation on a real-flagged
        // session must never pay real points, even though its currency snapshot is real.
        $owner = $this->owner('user');
        $machine = $this->machine(false);
        foreach (['code', 'annotation'] as $evidence) {
            $session = $this->openSession($owner, $machine);
            if ($evidence === 'code') {
                $session->update(['session_code' => 'DEMO-' . Str::random(8)]);
            } else {
                DB::table('demo_data_annotations')->insert(['entity_type' => 'recycling_sessions',
                    'entity_id' => $session->id, 'classification' => 'quarantine', 'revision' => 1,
                    'reason' => 'Unknown origin', 'created_at' => now()]);
            }
            $item = $this->item($session, ['status' => SessionItem::DROPPED, 'is_mock' => false,
                'dropped_at' => now(), 'deposit_job_id' => 'job-' . $evidence]);

            $this->assertSame([409, 'deposit_needs_check'], $this->refusal(fn () => $this->credit($session, $item, $machine)), $evidence);
            $this->assertSame([SessionItem::NEEDS_CHECK, 'record_class_conflict'],
                [$item->fresh()->status, $item->fresh()->reject_reason], $evidence);
            $session->update(['status' => 'completed', 'ended_at' => now()]);
        }
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, PointsHistory::count());
        $this->assertSame(20, (int) $owner->fresh()->total_points);
    }

    public function test_flag_off_demo_session_credits_nothing(): void
    {
        $owner = $this->owner('demo');
        $session = $this->openSession($owner, $this->machine(true));
        $item = $this->item($session);
        $this->flag(false);

        $this->assertSame([403, 'demo_role_disabled'], $this->refusal(fn () => $this->credit($session, $item)));

        $this->assertSame(SessionItem::CLASSIFIED, $item->fresh()->status);
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, DemoPointsHistory::count());
        $this->assertSame([20, 7], [(int) $owner->fresh()->total_points, (int) $owner->fresh()->demo_total_points]);
    }

    public function test_end_and_expiry_never_credit_again(): void
    {
        $owner = $this->owner('demo');
        $session = $this->openSession($owner, $this->machine(true));
        $this->credit($session, $this->item($session));

        Sanctum::actingAs($owner);
        $this->postJson("/api/sessions/{$session->session_code}/end")->assertOk()
            ->assertJsonPath('session.credit_currency', 'demo')
            ->assertJsonPath('session.points_earned', 0)
            ->assertJsonPath('session.demo_points_earned', 5)
            ->assertJsonPath('session.demo_end_points', 12);

        $other = $this->openSession($owner, $this->machine(true));
        $this->credit($other, $this->item($other));
        $other->forceFill(['updated_at' => now()->subHour()])->saveQuietly();
        Artisan::call('sessions:expire-stale');
        $this->assertSame('expired', $other->fresh()->status);

        $owner->refresh();
        $this->assertSame([20, 17], [(int) $owner->total_points, (int) $owner->demo_total_points]);
        $this->assertSame(2, DemoPointsHistory::count());
        $this->assertSame(0, PointsHistory::count());
    }
}
