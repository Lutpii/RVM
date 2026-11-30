<?php

namespace Tests\Feature\CashOut;

use App\Mail\CashOutPaidMail;
use App\Mail\CashOutRejectedMail;
use App\Models\AppSetting;
use App\Models\CashOutNotification;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\CashOut\CashOutNotifier;
use App\Services\CashOut\CashOutService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashOutNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;
    private ?\Closure $httpHandler = null;
    private int $messageId = 701;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringStartsWith('rvm_db_test', DB::connection()->getDatabaseName());
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'Asia/Kuala_Lumpur'));
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(function ($request, $options) {
            if ($this->httpHandler) return ($this->httpHandler)($request, $options);
            return Http::response(['ok' => true, 'result' => str_ends_with($request->url(), '/editMessageText') ? true : ['message_id' => $this->messageId++]]);
        });
        // Deliberately non-secret, non-production identifiers. Every request is faked.
        config(['services.telegram.bot_token' => 'testing-token', 'services.telegram.admin_chat_id' => 'testing-chat',
            'services.frontend_url' => 'https://cashout.test']);
        AppSetting::create(['key' => 'cash_out', 'version' => 1, 'value' => ['points_per_unit' => 100,
            'rm_per_unit' => 1.00, 'min_points' => 500, 'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => true]]);
        $this->user = User::create(['name' => 'Payout User', 'email' => 'notification-user@test.local', 'role' => 'user',
            'is_verified' => 1, 'total_points' => 10000, 'preferred_language' => 'en']);
        $this->admin = User::create(['name' => 'Payout Admin', 'email' => 'notification-admin@test.local', 'role' => 'admin', 'is_verified' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function input(): array
    {
        return ['operation_id' => (string) Str::uuid(), 'settings_version' => 1, 'points' => 500,
            'destination_type' => 'bank', 'provider' => 'maybank', 'account' => '701234564821', 'save' => true];
    }

    private function createRequest(): RewardRedemption
    {
        Sanctum::actingAs($this->user, ['*']);
        $id = $this->postJson('/api/user/redeem', $this->input())->assertCreated()->json('redemption.id');
        return RewardRedemption::findOrFail($id);
    }

    private function pay(RewardRedemption $r, string $reference = 'BANK-REF'): void
    {
        Sanctum::actingAs($this->admin, ['*']);
        $token = $this->postJson('/api/admin/cash-outs/' . $r->id . '/claim', ['action_id' => (string) Str::uuid()])
            ->assertOk()->json('claim_token');
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/paid', ['action_id' => (string) Str::uuid(),
            'claim_token' => $token, 'reference' => $reference])->assertOk()->assertJsonPath('status', 'paid');
    }

    private function notification(string $event, string $step): CashOutNotification
    {
        return CashOutNotification::where('event', $event)->where('step', $step)->sole();
    }

    public function test_paid_delivery_runs_after_the_response(): void
    {
        $r = $this->createRequest();
        $service = app(CashOutService::class);
        $claim = $service->claim($r, $this->admin, (string) Str::uuid());
        $service->markPaid($r, $this->admin, (string) Str::uuid(), $claim['claim_token'], 'MBB 2911 0099');
        $this->assertSame('pending', $this->notification('paid', 'edit')->status);
        app()->terminate();
        $this->assertSame('sent', $this->notification('paid', 'edit')->status);
    }

    public function test_paid_response_finishes_early(): void
    {
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);
        $token = $this->postJson('/api/admin/cash-outs/' . $r->id . '/claim', ['action_id' => (string) Str::uuid()])->json('claim_token');
        $response = $this->postJson('/api/admin/cash-outs/' . $r->id . '/paid', ['action_id' => (string) Str::uuid(),
            'claim_token' => $token, 'reference' => 'MBB 2911 0099'])->assertOk();
        $response->assertHeader('Connection', 'close')->assertHeader('Content-Length', (string) strlen($response->getContent()));
    }

    public function test_reject_response_finishes_early(): void
    {
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);
        $response = $this->postJson('/api/admin/cash-outs/' . $r->id . '/reject', ['action_id' => (string) Str::uuid(), 'reason_code' => 'not_registered'])->assertOk();
        $response->assertHeader('Connection', 'close')->assertHeader('Content-Length', (string) strlen($response->getContent()));
    }

    public function test_create_response_finishes_early(): void
    {
        Sanctum::actingAs($this->user, ['*']);
        $response = $this->postJson('/api/user/redeem', $this->input())->assertCreated();
        $response->assertHeader('Connection', 'close')->assertHeader('Content-Length', (string) strlen($response->getContent()));
    }

    public function test_created_sends_telegram_with_button_and_stores_message_id(): void
    {
        $r = $this->createRequest();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === 'testing-chat' && $request['parse_mode'] === 'HTML'
            && $request['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://cashout.test/#/admin?tab=cashout&id=' . $r->id
            && $request['reply_markup']['inline_keyboard'][0][0]['text'] === 'Open in admin'
            && str_contains($request['text'], '<b>New cash-out #' . $r->id . '</b>')
            && str_contains($request['text'], 'RM <code>5.00</code> (500 pts)')
            && str_contains($request['text'], '<code>701234564821</code>')
            && str_contains($request['text'], 'Maybank account (same bank)')
            && str_contains($request['text'], '2026-12-01 12:00'));
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id);
        $step = $this->notification('created', 'send');
        $this->assertSame('sent', $step->status);
        $this->assertSame(1, $step->attempts);
        $this->assertNotNull($step->sent_at);
        Mail::assertNothingSent();
    }

    public function test_paid_edits_and_replies_and_mails_user(): void
    {
        $r = $this->createRequest();
        $this->pay($r);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/editMessageText') && $request['message_id'] === 701
            && str_contains($request['text'], 'PAID') && str_contains($request['text'], 'BANK-REF'));
        Http::assertSent(fn ($request) => ($request['reply_parameters']['message_id'] ?? null) === 701
            && str_contains($request['text'], 'Paid by Payout Admin'));
        Mail::assertSent(CashOutPaidMail::class, fn ($mail) => $mail->hasTo($this->user->email)
            && str_contains($mail->render(), 'BANK-REF') && str_contains($mail->render(), 'RM 5.00'));
        foreach (['edit', 'reply', 'mail'] as $step) $this->assertSame('sent', $this->notification('paid', $step)->status);
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id, 'The reply message ID must not replace the root message ID.');
    }

    public function test_log_mailer_queues_no_email_step(): void
    {
        config(['mail.default' => 'log']);
        $r = $this->createRequest();
        $this->pay($r);

        $this->assertDatabaseMissing('cash_out_notifications', ['redemption_id' => $r->id, 'channel' => 'email']);
        foreach ([['created', 'send'], ['paid', 'edit'], ['paid', 'reply']] as [$event, $step]) {
            $this->assertDatabaseHas('cash_out_notifications', ['redemption_id' => $r->id,
                'channel' => 'telegram', 'event' => $event, 'step' => $step, 'status' => 'sent']);
        }
        Mail::assertNothingSent();
    }

    public function test_admin_detail_reports_email_enabled(): void
    {
        $mailer = config('mail.default');
        $this->assertNotSame('log', $mailer, 'The testing mailer must exercise the enabled branch.');
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);

        foreach (['log' => false, $mailer => true] as $driver => $enabled) {
            config(['mail.default' => $driver]);
            $this->getJson('/api/admin/cash-outs/' . $r->id)->assertOk()
                ->assertJsonPath('cash_out.email_enabled', $enabled);
            $this->getJson('/api/admin/cash-outs')->assertOk()
                ->assertJsonPath('cash_outs.data.0.email_enabled', $enabled);
        }
    }

    public function test_rejected_edits_replies_and_mails_with_reason(): void
    {
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/reject', ['action_id' => (string) Str::uuid(),
            'reason_code' => 'other', 'reason_text' => 'Wallet is not registered'])->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/editMessageText')
            && str_contains($request['text'], 'REJECTED') && str_contains($request['text'], 'Wallet is not registered')
            && str_contains($request['text'], '500 pts returned'));
        Http::assertSent(fn ($request) => ($request['reply_parameters']['message_id'] ?? null) === 701
            && str_contains($request['text'], 'Rejected by Payout Admin'));
        Mail::assertSent(CashOutRejectedMail::class, fn ($mail) => $mail->hasTo($this->user->email)
            && str_contains($mail->render(), 'Wallet is not registered') && str_contains($mail->render(), '500'));
        $this->assertSame('sent', $this->notification('rejected', 'mail')->status);
    }

    public function test_telegram_failure_does_not_break_create_or_paid(): void
    {
        $this->httpHandler = fn () => Http::response(['ok' => false], 500);
        $r = $this->createRequest();
        $this->assertSame('failed', $this->notification('created', 'send')->status);
        $this->assertNotEmpty($this->notification('created', 'send')->last_error);
        $this->pay($r);
        $this->assertSame('paid', $r->fresh()->payout_status);
        $this->assertSame('failed', $this->notification('paid', 'edit')->status);
        $this->assertSame('failed', $this->notification('paid', 'reply')->status);
        $this->assertSame('sent', $this->notification('paid', 'mail')->status);
        Mail::assertSent(CashOutPaidMail::class);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_missing_token_is_noop_marked_failed(): void
    {
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
        $this->createRequest();
        Http::assertNothingSent();
        $this->assertSame('failed', $this->notification('created', 'send')->status);
        $this->assertNotEmpty($this->notification('created', 'send')->last_error);
    }

    public function test_resend_retries_only_failed_steps(): void
    {
        $r = $this->createRequest();
        $failReply = true;
        $this->httpHandler = function ($request) use (&$failReply) {
            return Http::response(['ok' => !$failReply || !isset($request['reply_parameters']), 'result' => true],
                $failReply && isset($request['reply_parameters']) ? 500 : 200);
        };
        $this->pay($r);
        $this->assertSame('sent', $this->notification('paid', 'edit')->status);
        $this->assertSame('failed', $this->notification('paid', 'reply')->status);
        $before = Http::recorded()->count();
        $failReply = false;
        $this->httpHandler = fn ($request) => Http::response(['ok' => true, 'result' => ['message_id' => 702]]);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])->assertOk();
        $this->assertSame($before + 1, Http::recorded()->count());
        $this->assertSame(2, $this->notification('paid', 'reply')->attempts);
        $this->assertSame(1, $this->notification('paid', 'edit')->attempts);
        $this->assertSame(1, $this->notification('paid', 'mail')->attempts);
        $this->assertSame('sent', $this->notification('paid', 'reply')->status);
        $this->assertNull($this->notification('paid', 'reply')->last_error);
        Mail::assertSentCount(1);
    }

    // X40: the admin UI now offers Resend on active requests and for stuck pending steps.
    public function test_resend_while_awaiting_retries_failed_created_send_without_changing_status(): void
    {
        $this->httpHandler = fn () => Http::response(['ok' => false], 500);
        $r = $this->createRequest();
        $this->assertSame('failed', $this->notification('created', 'send')->status);
        $this->httpHandler = null;
        Sanctum::actingAs($this->admin, ['*']);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('status', 'pending');
        $this->assertSame('sent', $this->notification('created', 'send')->status);
        $this->assertSame('pending', $r->fresh()->payout_status);
        $this->assertNotNull($r->fresh()->telegram_message_id);
    }

    public function test_resend_delivers_a_step_left_pending_after_settlement(): void
    {
        $r = $this->createRequest();
        $this->pay($r);
        // Simulates a process that died after the Paid commit, before delivery was recorded.
        $this->notification('paid', 'mail')->update(['status' => 'pending']);
        Mail::fake();
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('status', 'paid');
        $this->assertSame('sent', $this->notification('paid', 'mail')->status);
        Mail::assertSent(CashOutPaidMail::class);
    }

    public function test_edit_without_message_id_sends_fresh_message(): void
    {
        $this->httpHandler = fn () => Http::response(['ok' => false], 500);
        $r = $this->createRequest();
        $this->assertNull($r->telegram_message_id);
        $this->httpHandler = null;
        $this->pay($r);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && !isset($request['reply_parameters'])
            && str_contains($request['text'], 'PAID') && str_contains($request['text'], 'BANK-REF'));
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id);
        $this->assertSame('sent', $this->notification('paid', 'edit')->status);
    }

    public function test_stale_created_send_is_corrected_to_latest_state(): void
    {
        $changed = false;
        $this->httpHandler = function ($request) use (&$changed) {
            if (!$changed && str_ends_with($request->url(), '/sendMessage')) {
                $changed = true;
                RewardRedemption::latest('id')->firstOrFail()->update(['payout_status' => 'paid', 'payout_reference' => 'LATE-REF', 'paid_at' => now(), 'paid_by' => $this->admin->id]);
            }
            return Http::response(['ok' => true, 'result' => ['message_id' => 701]]);
        };
        $r = $this->createRequest();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/editMessageText') && $request['message_id'] === 701
            && str_contains($request['text'], 'PAID') && str_contains($request['text'], 'LATE-REF'));
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id);
        $this->assertSame('sent', $this->notification('created', 'send')->status);
    }

    public function test_html_is_escaped(): void
    {
        $this->user->update(['name' => '<b>x</b>']);
        $this->admin->update(['name' => '<i>admin</i>']);
        $r = $this->createRequest();
        $this->pay($r, '<b>REF</b>');
        Http::assertSent(fn ($request) => str_contains($request['text'], '&lt;b&gt;x&lt;/b&gt;') && !str_contains($request['text'], '<b>x</b>'));
        Http::assertSent(fn ($request) => str_contains($request['text'], '&lt;b&gt;REF&lt;/b&gt;') && !str_contains($request['text'], '<b>REF</b>'));
        Http::assertSent(fn ($request) => str_contains($request['text'], '&lt;i&gt;admin&lt;/i&gt;') && !str_contains($request['text'], '<i>admin</i>'));
        Mail::assertSent(CashOutPaidMail::class, fn ($mail) => str_contains($mail->render(), '&lt;b&gt;REF&lt;/b&gt;')
            && !str_contains($mail->render(), '<b>REF</b>'));
    }

    public static function languages(): array
    {
        return [['en', 'Your cash-out has been paid.'], ['my', 'Pengeluaran tunai anda telah dibayar.'], ['id', 'Penarikan tunai Anda telah dibayar.']];
    }

    #[DataProvider('languages')]
    public function test_mail_uses_preferred_language(string $locale, string $text): void
    {
        $this->user->update(['preferred_language' => $locale]);
        $this->pay($this->createRequest());
        Mail::assertSent(CashOutPaidMail::class, fn ($mail) => $mail->locale === $locale && str_contains($mail->render(), $text));
    }

    public function test_delivery_waits_for_commit_and_rollback_discards_it(): void
    {
        try {
            DB::transaction(function () {
                app(CashOutService::class)->create($this->user, $this->input());
                Http::assertNothingSent();
                Mail::assertNothingSent();
                $this->assertSame('pending', $this->notification('created', 'send')->status);
                throw new \RuntimeException('Rollback request');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Rollback request', $e->getMessage());
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('cash_out_notifications', 0);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        DB::transaction(function () {
            app(CashOutService::class)->create($this->user, $this->input());
            Http::assertNothingSent();
        });
        Http::assertNothingSent();
        app()->terminate();
        Http::assertSentCount(1);
    }

    public function test_timeout_is_five_seconds_and_errors_do_not_store_credentials(): void
    {
        $this->httpHandler = function ($request, $options) {
            $this->assertEquals(5, $options['timeout']);
            throw new \Illuminate\Http\Client\ConnectionException('Transport failed at testing-token for testing-chat');
        };
        $this->createRequest();
        $error = $this->notification('created', 'send')->last_error;
        $this->assertNotEmpty($error);
        $this->assertStringNotContainsString('testing-token', $error);
        $this->assertStringNotContainsString('testing-chat', $error);
    }

    public function test_dispatch_does_not_repeat_completed_steps_and_resend_requires_admin(): void
    {
        $r = $this->createRequest();
        app(CashOutNotifier::class)->dispatch($r->id);
        Http::assertSentCount(1);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_failed_event_mails_user_with_refund_details(): void
    {
        $r = $this->createRequest();
        $r->update(['payout_status' => 'failed', 'refunded_at' => now()]);
        app(CashOutNotifier::class)->queueFor($r, 'failed');
        app(CashOutNotifier::class)->dispatch($r->id);
        Mail::assertSent(CashOutRejectedMail::class, fn ($mail) => str_contains($mail->render(), 'could not be completed')
            && str_contains($mail->render(), '500'));
        $this->assertSame('sent', $this->notification('failed', 'mail')->status);
    }

    public function test_resend_reuses_root_and_unchanged_edit_is_success(): void
    {
        $this->httpHandler = fn () => Http::response(['ok' => false], 500);
        $r = $this->createRequest();
        $this->httpHandler = null;
        $this->pay($r);
        $before = Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage'))->count();
        $this->httpHandler = fn () => Http::response(['ok' => false, 'description' => 'Bad Request: message is not modified'], 400);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])->assertOk();
        $this->assertSame($before, Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage'))->count());
        $this->assertSame(701, (int) $r->fresh()->telegram_message_id);
        $this->assertSame('sent', $this->notification('created', 'send')->status);
        Mail::assertSentCount(1);
    }

    public function test_mail_failure_does_not_break_paid_or_telegram(): void
    {
        $r = $this->createRequest();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('testing-smtp-password'));
        $this->pay($r);
        $this->assertSame('paid', $r->fresh()->payout_status);
        $this->assertSame('sent', $this->notification('paid', 'edit')->status);
        $this->assertSame('sent', $this->notification('paid', 'reply')->status);
        $this->assertSame('failed', $this->notification('paid', 'mail')->status);
        $this->assertStringNotContainsString('testing-smtp-password', $this->notification('paid', 'mail')->last_error);
    }

    public function test_resend_action_retry_returns_stored_result_without_repeating_delivery(): void
    {
        $this->httpHandler = fn () => Http::response(['ok' => false], 500);
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);
        $input = ['action_id' => (string) Str::uuid()];
        $url = '/api/admin/cash-outs/' . $r->id . '/resend-notification';
        $first = $this->postJson($url, $input)->assertOk()->json();
        $this->assertSame($first, $this->postJson($url, $input)->assertOk()->json());
        Http::assertSentCount(2);
        $this->assertSame(2, $this->notification('created', 'send')->attempts);
        $this->assertDatabaseCount('cash_out_actions', 1);
        $this->assertDatabaseHas('cash_out_actions', ['action_id' => $input['action_id'], 'action' => 'resend']);
        $this->assertDatabaseHas('admin_logs', ['action' => 'cash_out_resend', 'target_id' => $r->id]);
        $this->assertSame('pending', $r->fresh()->payout_status);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_resend_does_not_expose_or_change_another_admins_claim(): void
    {
        $r = $this->createRequest();
        Sanctum::actingAs($this->admin, ['*']);
        $claim = $this->postJson('/api/admin/cash-outs/' . $r->id . '/claim', ['action_id' => (string) Str::uuid()])->assertOk();
        $token = $claim->json('claim_token');
        $other = User::create(['name' => 'Other Admin', 'email' => 'notification-other@test.local', 'role' => 'admin', 'is_verified' => 1]);
        Sanctum::actingAs($other, ['*']);
        $this->postJson('/api/admin/cash-outs/' . $r->id . '/resend-notification', ['action_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('claim_token', null);
        $this->assertSame($token, $r->fresh()->claim_token);
        $this->assertSame($this->admin->id, (int) $r->fresh()->claimed_by);
        $this->assertSame('processing', $r->fresh()->payout_status);
        Http::assertSentCount(1);
    }
}
