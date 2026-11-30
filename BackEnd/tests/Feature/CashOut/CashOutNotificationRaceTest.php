<?php

namespace Tests\Feature\CashOut;

use App\Models\AppSetting;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\CashOut\CashOutNotifier;
use App\Services\CashOut\CashOutService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashOutNotificationRaceTest extends TestCase
{
    // Fixtures must be committed so the peer connection can see them.
    use DatabaseMigrations;
    use EmulatesTidbSnapshot;

    private int $messageId = 701;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Asia/Kuala_Lumpur'));
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(fn ($request) => Http::response(['ok' => true,
            'result' => str_ends_with($request->url(), '/editMessageText') ? true : ['message_id' => $this->messageId++]]));
        config(['services.telegram.bot_token' => 'testing-token', 'services.telegram.admin_chat_id' => 'testing-chat',
            'services.frontend_url' => 'https://cashout.test']);
        AppSetting::create(['key' => 'cash_out', 'version' => 1, 'value' => ['points_per_unit' => 100,
            'rm_per_unit' => 1.00, 'min_points' => 500, 'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => true]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dispatch_waiting_behind_paid_uses_current_state(): void
    {
        $user = User::create(['name' => 'Race User', 'email' => 'race-user@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 10000, 'preferred_language' => 'en']);
        $admin = User::create(['name' => 'Race Admin', 'email' => 'race-admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
        $r = app(CashOutService::class)->create($user, ['operation_id' => (string) Str::uuid(), 'settings_version' => 1,
            'points' => 500, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789']);
        app()->terminate(); // Created delivery now runs after the response lifecycle.
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id);

        // The dispatcher's snapshot predates Paid; Paid commits while it waits for the redemption lock.
        $this->afterStaleSnapshot(function ($peer) use ($r, $admin) {
            $peer->table('reward_redemptions')->where('id', $r->id)->update(['payout_status' => 'paid',
                'payout_reference' => 'REF-RACE', 'paid_at' => now(), 'paid_by' => $admin->id]);
            foreach ([['telegram', 'edit'], ['telegram', 'reply'], ['email', 'mail']] as [$channel, $step]) {
                $peer->table('cash_out_notifications')->insert(['redemption_id' => $r->id, 'event' => 'paid',
                    'channel' => $channel, 'step' => $step, 'created_at' => now(), 'updated_at' => now()]);
            }
        }, fn () => app(CashOutNotifier::class)->dispatch($r->id));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/editMessageText')
            && str_contains($request['text'], 'PAID · #' . $r->id . ' · ref REF-RACE'));
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/editMessageText')
            && str_contains($request['text'], 'New cash-out'));
    }
}
