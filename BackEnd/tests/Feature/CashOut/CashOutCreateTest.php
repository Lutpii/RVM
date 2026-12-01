<?php

namespace Tests\Feature\CashOut;

use App\Models\AppSetting;
use App\Models\PointsHistory;
use App\Models\QrSession;
use App\Models\RewardRedemption;
use App\Models\RvmMachine;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\CashOutNotifier;
use App\Services\CashRedeemSettingsService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Laravel\Sanctum\Sanctum;

class CashOutCreateTest extends TestCase
{
    // Fixtures must be committed for the independent connection in the lock test.
    use DatabaseMigrations;
    use EmulatesTidbSnapshot;
    use MakesRedemptions;

    private User $user;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertStringStartsWith('rvm_db_test_', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_chat_id' => null]);
        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00', 'Asia/Kuala_Lumpur'));
        $path = app(CashRedeemSettingsService::class)->path();
        if (is_file($path)) {
            unlink($path);
        }
        AppSetting::create(['key' => 'cash_out', 'version' => 1, 'value' => [
            'points_per_unit' => 100, 'rm_per_unit' => 1.00, 'min_points' => 500,
            'daily_max_sen' => 5000, 'payout_method' => 'manual', 'confirmed' => true,
        ]]);
        $this->user = $this->makeUser();
        Sanctum::actingAs($this->user, ['*']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->app->detectEnvironment(fn () => 'testing');
        parent::tearDown();
    }

    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Cash-out User', 'email' => Str::uuid() . '@test.local',
            'role' => 'user', 'is_verified' => 1, 'total_points' => 10000,
        ], $overrides));
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'operation_id' => (string) Str::uuid(), 'settings_version' => 1, 'points' => 500,
            'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789', 'save' => true,
        ], $overrides);
    }

    private function cashRow(array $overrides = []): RewardRedemption
    {
        return $this->realRedemption(array_merge([
            'user_id' => $this->user->id, 'reward_name' => 'Cash Redemption', 'points_spent' => 500,
            'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789',
            'destination_type' => 'ewallet', 'payout_status' => 'paid', 'payout_method' => 'manual',
            'amount_sen' => 500, 'cash_amount_rm' => '5.00', 'provenance' => 'live',
            'user_name_snapshot' => $this->user->name, 'user_email_snapshot' => $this->user->email,
        ], $overrides));
    }

    public function test_history_includes_claim_refund_times_and_bank_code(): void
    {
        $bank = $this->cashRow(['destination_type' => 'bank', 'bank_code' => 'maybank',
            'ewallet_provider' => 'Maybank', 'ewallet_account' => '701234564821', 'payout_status' => 'pending']);
        $wallet = $this->cashRow();
        $rows = collect($this->getJson('/api/user/redemptions')->assertOk()->json('redemptions'))->keyBy('id');
        $this->assertSame('maybank', $rows[$bank->id]['destination']['bank_code'] ?? null);
        $this->assertArrayHasKey('bank_code', $rows[$wallet->id]['destination']);
        $this->assertNull($rows[$wallet->id]['destination']['bank_code']);
        $this->assertArrayHasKey('claimed_at', $rows[$bank->id]);
        $this->assertNull($rows[$bank->id]['claimed_at']);
        $admin = $this->makeUser(['role' => 'admin']);
        app(CashOutService::class)->reject($bank, $admin, (string) Str::uuid(), 'not_registered', null);
        $rows = collect($this->getJson('/api/user/redemptions')->assertOk()->json('redemptions'))->keyBy('id');
        $this->assertNotNull($rows[$bank->id]['refunded_at']);
        $wallet->update(['claimed_at' => now()]);
        $rows = collect($this->getJson('/api/user/redemptions')->assertOk()->json('redemptions'))->keyBy('id');
        $this->assertNotNull($rows[$wallet->id]['claimed_at']);
    }

    public function test_creates_pending_request_and_debits_points(): void
    {
        $response = $this->postJson('/api/user/redeem', $this->input())->assertCreated()
            ->assertJsonPath('success', true)->assertJsonPath('redemption.status', 'pending')
            ->assertJsonPath('redemption.amount_sen', 500)->assertJsonPath('total_points', 9500)
            ->assertJsonPath('redemption.destination', ['type' => 'ewallet', 'provider' => 'GrabPay', 'bank_code' => null, 'masked' => '+60 12-••• 6789'])
            ->assertJsonPath('redemption.due_at', '2026-12-01T10:00:00+08:00');
        $r = RewardRedemption::findOrFail($response->json('redemption.id'));
        $this->assertSame('pending', $r->payout_status);
        $this->assertSame('manual', $r->payout_method);
        $this->assertSame('live', $r->provenance);
        $this->assertSame('60123456789', $r->ewallet_account);
        $this->assertSame($this->user->name, $r->user_name_snapshot);
        $this->assertSame($this->user->email, $r->user_email_snapshot);
        $this->assertEquals(['points_per_unit' => 100, 'rm_per_unit' => 1.00, 'version' => 1], $r->rate_snapshot);
        $this->assertEquals(5.00, $r->cash_amount_rm);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseHas('points_history', ['user_id' => $this->user->id, 'type' => 'redeemed', 'points_change' => -500, 'balance_after' => 9500]);
        $this->assertDatabaseCount('points_history', 1);
    }

    public function test_response_never_says_sent(): void
    {
        foreach (['en' => ['received', 'Cash-out request'], 'my' => ['diterima', 'Permintaan pengeluaran tunai'],
            'id' => ['diterima', 'Permintaan penarikan tunai']] as $locale => [$received, $ledgerLabel]) {
            $response = $this->withHeader('X-App-Locale', $locale)->postJson('/api/user/redeem', $this->input())->assertCreated();
            $message = strtolower($response->json('message'));
            $this->assertStringContainsString($received, $message);
            $this->assertDoesNotMatchRegularExpression('/\b(sent|dihantar|dikirim)\b/', $message);
            $this->assertStringContainsString($ledgerLabel, PointsHistory::orderByDesc('id')->firstOrFail()->description);
            RewardRedemption::findOrFail($response->json('redemption.id'))->update(['payout_status' => 'paid']);
        }
    }

    public function test_same_operation_id_returns_original_even_after_paid(): void
    {
        $input = $this->input();
        $id = $this->postJson('/api/user/redeem', $input)->assertCreated()->json('redemption.id');
        RewardRedemption::findOrFail($id)->update(['payout_status' => 'paid', 'payout_reference' => 'BANK-001', 'paid_at' => now()]);
        $this->user->update(['total_points' => 0]);
        $settings = AppSetting::findOrFail('cash_out');
        $settings->update(['version' => 2, 'value' => array_replace($settings->value, ['confirmed' => false, 'rm_per_unit' => 2.00])]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->postJson('/api/user/redeem', $input)->assertCreated()
            ->assertJsonPath('redemption.id', $id)->assertJsonPath('redemption.status', 'paid')
            ->assertJsonPath('redemption.amount_sen', 500)->assertJsonPath('total_points', 0);
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(0, (int) $this->user->fresh()->total_points);
    }

    public function test_same_operation_id_different_payload_is_409(): void
    {
        $input = $this->input();
        $this->postJson('/api/user/redeem', $input)->assertCreated();
        $settings = AppSetting::findOrFail('cash_out');
        $settings->update(['version' => 2, 'value' => array_replace($settings->value, ['confirmed' => false])]);
        $this->app->detectEnvironment(fn () => 'production');
        foreach ([['points' => 600], ['provider' => 'MAE'], ['account' => 'bad-number']] as $change) {
            $this->postJson('/api/user/redeem', array_replace($input, $change))->assertConflict()->assertJsonPath('code', 'operation_conflict');
        }
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_stale_settings_version_is_409_with_new_settings(): void
    {
        $settings = AppSetting::findOrFail('cash_out');
        $settings->update(['version' => 2, 'value' => array_replace($settings->value, ['rm_per_unit' => 2.00])]);
        $this->postJson('/api/user/redeem', $this->input())->assertConflict()
            ->assertJsonPath('code', 'settings_changed')->assertJsonPath('settings.version', 2)->assertJsonPath('settings.rm_per_unit', 2);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
    }

    public function test_second_active_request_rejected(): void
    {
        $id = $this->postJson('/api/user/redeem', $this->input())->assertCreated()->json('redemption.id');
        foreach (['pending', 'processing'] as $status) {
            RewardRedemption::findOrFail($id)->update(['payout_status' => $status]);
            $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'active_exists');
        }
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_daily_limit_counts_pending_processing_paid_live_only(): void
    {
        $this->cashRow(['payout_status' => 'pending', 'amount_sen' => 500]);
        $this->cashRow(['payout_status' => 'processing', 'amount_sen' => 500]);
        $this->cashRow(['amount_sen' => 1000]);
        $this->cashRow(['amount_sen' => 4000, 'cash_amount_rm' => '40.00', 'provenance' => 'legacy']);
        $this->cashRow(['payout_status' => 'rejected', 'amount_sen' => 2000]);
        $this->cashRow(['payout_status' => 'failed', 'amount_sen' => 2000]);
        $this->cashRow(['user_id' => $this->makeUser()->id, 'amount_sen' => 1000]);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 3000);
        RewardRedemption::where('user_id', $this->user->id)->whereIn('payout_status', ['pending', 'processing'])->update(['payout_status' => 'paid']);
        $this->postJson('/api/user/redeem', $this->input(['points' => 3100]))->assertUnprocessable()
            ->assertJsonPath('code', 'daily_limit')->assertJsonPath('remaining_sen', 3000);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->postJson('/api/user/redeem', $this->input(['points' => 3000]))->assertCreated()->assertJsonPath('redemption.amount_sen', 3000);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 0);
    }

    public function test_daily_limit_resets_at_kl_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 15:59:59', 'UTC'));
        $this->cashRow(['amount_sen' => 5000, 'created_at' => now()]);
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 0);
        Carbon::setTestNow(Carbon::parse('2026-11-30 16:00:00', 'UTC'));
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 5000);
        $this->postJson('/api/user/redeem', $this->input())->assertCreated();
    }

    public function test_min_points_and_multiple_rules(): void
    {
        $this->postJson('/api/user/redeem', $this->input(['points' => 100]))->assertUnprocessable()->assertJsonPath('code', 'min_points');
        $this->postJson('/api/user/redeem', $this->input(['points' => 550]))->assertUnprocessable()->assertJsonPath('code', 'not_multiple');
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
    }

    public function test_insufficient_points(): void
    {
        $this->user->update(['total_points' => 100]);
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'insufficient_points');
        $this->assertSame(100, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_unknown_provider_mae_rejected(): void
    {
        $this->postJson('/api/user/redeem', $this->input(['provider' => 'MAE']))->assertUnprocessable()->assertJsonPath('code', 'invalid_destination');
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
    }

    public function test_bank_destination_saved_and_masked(): void
    {
        $this->postJson('/api/user/redeem', $this->input(['destination_type' => 'bank', 'provider' => 'maybank', 'account' => '7012-3456 4821']))
            ->assertCreated()->assertJsonPath('redemption.destination', ['type' => 'bank', 'provider' => 'Maybank', 'bank_code' => 'maybank', 'masked' => '•••• 4821']);
        $this->assertDatabaseHas('user_payout_accounts', ['user_id' => $this->user->id, 'destination_type' => 'bank',
            'provider' => 'maybank', 'bank_code' => 'maybank', 'account' => '701234564821']);
        $accounts = $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonPath('accounts.0.masked', '•••• 4821');
        $this->assertStringNotContainsString('701234564821', $accounts->getContent());
        $history = $this->getJson('/api/user/redemptions')->assertOk()->assertJsonPath('redemptions.0.destination.masked', '•••• 4821');
        $this->assertStringNotContainsString('701234564821', $history->getContent());
    }

    public function test_odd_mobile_formats_reuse_one_saved_account(): void
    {
        foreach (['012-345 6789', '+60 12 345 6789', '60123456789'] as $account) {
            $id = $this->postJson('/api/user/redeem', $this->input(['account' => $account]))->assertCreated()->json('redemption.id');
            RewardRedemption::findOrFail($id)->update(['payout_status' => 'paid']);
            Carbon::setTestNow(now()->addSecond());
        }
        $this->assertDatabaseCount('user_payout_accounts', 1);
        $this->assertSame('60123456789', UserPayoutAccount::firstOrFail()->account);
        $this->assertTrue(UserPayoutAccount::firstOrFail()->last_used_at->equalTo(now()->subSecond()));
        $this->assertSame(8500, (int) $this->user->fresh()->total_points);
    }

    public function test_sixth_destination_used_without_saving(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'ewallet',
                'provider' => 'GrabPay', 'account' => '6012345678' . $i]);
        }
        $this->postJson('/api/user/redeem', $this->input(['account' => '0198765432', 'save' => true]))->assertCreated();
        $this->assertDatabaseCount('user_payout_accounts', 5);
        $this->assertDatabaseMissing('user_payout_accounts', ['account' => '60198765432']);
        $this->assertDatabaseHas('reward_redemptions', ['ewallet_account' => '60198765432', 'payout_status' => 'pending']);
    }

    public function test_saved_account_of_other_user_rejected(): void
    {
        $account = $this->realPayoutAccount(['user_id' => $this->makeUser()->id, 'destination_type' => 'ewallet',
            'provider' => 'GrabPay', 'account' => '60123456789']);
        $this->postJson('/api/user/redeem', $this->input(['payout_account_id' => $account->id]))
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_destination');
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    public function test_kiosk_token_forbidden_on_all_new_user_routes(): void
    {
        $account = $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '60123456789']);
        $machine = RvmMachine::create(['machine_code' => 'CASH-TEST', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'cash-qr', 'kiosk_token' => 'cash-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->user->id, 'expires_at' => now()->addMinutes(5)]);
        $this->withHeader('X-Kiosk-Token', 'cash-kiosk');
        foreach ([['GET', '/api/user/cash-out/config'], ['GET', '/api/user/payout-accounts'],
            ['POST', '/api/user/payout-accounts'], ['DELETE', '/api/user/payout-accounts/' . $account->id], ['POST', '/api/user/redeem'], ['GET', '/api/user/redemptions']] as [$method, $url]) {
            $this->json($method, $url, $this->input())->assertForbidden()->assertJsonPath('message', __('messages.redeem_own_account_only'));
        }
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseHas('user_payout_accounts', ['id' => $account->id]);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
    }

    public function test_kiosk_token_only_cannot_save_a_payout_account(): void
    {
        $this->assertKioskCannotSaveAccount(false);
    }

    public function test_bearer_plus_kiosk_header_cannot_save_a_payout_account(): void
    {
        $this->assertKioskCannotSaveAccount(true);
    }

    private function assertKioskCannotSaveAccount(bool $withBearer): void
    {
        // Drop Sanctum::actingAs: these requests must exercise real token headers.
        app('auth')->forgetGuards();
        config(['auth.defaults.guard' => 'web']);
        $machine = RvmMachine::create(['machine_code' => 'SAVE-TEST', 'name' => 'Kiosk', 'location_name' => 'Lobby', 'status' => 'active']);
        QrSession::create(['machine_id' => $machine->id, 'qr_token' => 'save-qr', 'kiosk_token' => 'save-kiosk',
            'status' => 'scanned', 'scanned_by' => $this->user->id, 'expires_at' => now()->addMinutes(5)]);
        $headers = ['X-Kiosk-Token' => 'save-kiosk'];
        if ($withBearer) {
            $headers['Authorization'] = 'Bearer ' . $this->user->createToken('save-test')->plainTextToken;
        }
        $this->withHeaders($headers)->postJson('/api/user/payout-accounts', [
            'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789',
        ])->assertForbidden()->assertJsonPath('message', __('messages.redeem_own_account_only'));
        $this->assertDatabaseCount('user_payout_accounts', 0);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
    }

    public function test_closed_in_production_until_confirmed(): void
    {
        $settings = AppSetting::findOrFail('cash_out');
        $settings->update(['value' => array_replace($settings->value, ['confirmed' => false])]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('open', false);
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'closed');
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    public function test_user_row_is_locked_during_create(): void
    {
        config(['database.connections.cash_out_lock' => config('database.connections.mysql')]);
        $blocker = DB::connection('cash_out_lock');
        $timeout = (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocker->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocker->beginTransaction();
        $blocker->table('users')->where('id', $this->user->id)->lockForUpdate()->first();
        $timedOut = false;
        try {
            // Both values would fail later checks, proving the user lock is first.
            app(CashOutService::class)->create($this->user, $this->input(['points' => 100, 'settings_version' => 0]));
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) $e->errorInfo[1]);
            $timedOut = true;
        } finally {
            $blocker->rollBack();
            DB::disconnect('cash_out_lock');
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }
        $this->assertTrue($timedOut, 'Create must wait for the other connection to release the user row.');
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('reward_redemptions', 0);
    }

    private function peerCashRow(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->user->id, 'reward_name' => 'Cash Redemption', 'points_spent' => 500,
            'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789', 'destination_type' => 'ewallet',
            'payout_status' => 'pending', 'payout_method' => 'manual', 'amount_sen' => 500, 'cash_amount_rm' => '5.00',
            'is_demo' => false, 'provenance' => 'live', 'user_name_snapshot' => 'x', 'user_email_snapshot' => 'x@test.local',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);
    }

    public function test_active_request_committed_during_lock_wait_is_seen(): void
    {
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('reward_redemptions')->insert($this->peerCashRow()),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
        );
        $this->assertSame('active_exists', $code);
    }

    public function test_legacy_and_quarantined_active_requests_block_real_admissions(): void
    {
        foreach (['pending', 'processing'] as $status) {
            foreach (['unresolved', 'quarantine'] as $class) {
                $row = $this->cashRow(['payout_status' => $status])->forceFill(['is_demo' => null]);
                $row->save();
                if ($class === 'quarantine') {
                    DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions',
                        'entity_id' => $row->id, 'revision' => 1, 'classification' => 'quarantine',
                        'reason' => 'Needs review', 'created_at' => now()]);
                }
                $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('active.id', $row->id);
                $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()->assertJsonPath('code', 'active_exists');
                $row->update(['payout_status' => 'rejected']);
            }
        }
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_real_daily_limit_includes_legacy_and_quarantined_obligations(): void
    {
        $this->cashRow(['amount_sen' => 2200])->forceFill(['is_demo' => null])->save();
        $quarantined = $this->cashRow(['amount_sen' => 2400]);
        DB::table('demo_data_annotations')->insert(['entity_type' => 'reward_redemptions',
            'entity_id' => $quarantined->id, 'revision' => 1, 'classification' => 'quarantine',
            'reason' => 'Needs review', 'created_at' => now()]);
        $this->cashRow(['amount_sen' => 5000, 'payout_method' => 'simulated'])->forceFill(['is_demo' => null])->save();
        $this->cashRow(['user_id' => $this->makeUser()->id, 'amount_sen' => 5000])->forceFill(['is_demo' => null])->save();

        $this->getJson('/api/user/cash-out/config')->assertOk()->assertJsonPath('remaining_today_sen', 400);
        $this->postJson('/api/user/redeem', $this->input())->assertUnprocessable()
            ->assertJsonPath('code', 'daily_limit')->assertJsonPath('remaining_sen', 400);
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('points_history', 0);
    }

    public function test_legacy_admission_guards_use_current_reads_after_lock_wait(): void
    {
        foreach (['pending' => 'active_exists', 'paid' => 'daily_limit'] as $status => $expected) {
            $code = $this->afterStaleSnapshot(
                fn ($peer) => $peer->table('reward_redemptions')->insert($this->peerCashRow([
                    'is_demo' => null, 'payout_status' => $status, 'amount_sen' => 5000,
                ])),
                fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
            );
            $this->assertSame($expected, $code);
            RewardRedemption::where('user_id', $this->user->id)->delete();
        }
    }

    public function test_create_refuses_user_suspended_while_waiting(): void
    {
        // The request passed EnsureAccountActive; an admin suspends the user before the lock is taken.
        [$code, $rows, $points] = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('users')->where('id', $this->user->id)->update(['account_status' => 'suspended']),
            fn () => [
                $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
                RewardRedemption::where('user_id', $this->user->id)->lockForUpdate()->count(),
                (int) User::whereKey($this->user->id)->lockForUpdate()->value('total_points'),
            ],
        );
        $this->assertSame('account_suspended', $code);
        $this->assertSame(0, $rows);
        $this->assertSame((int) $this->user->total_points, $points);
    }

    public function test_daily_total_committed_during_lock_wait_is_counted(): void
    {
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('reward_redemptions')->insert($this->peerCashRow(['payout_status' => 'paid', 'amount_sen' => 5000, 'cash_amount_rm' => '50.00'])),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
        );
        $this->assertSame('daily_limit', $code);
    }

    public function test_saved_cap_counts_accounts_committed_during_lock_wait(): void
    {
        $count = $this->afterStaleSnapshot(
            function ($peer) {
                foreach (range(1, 5) as $i) {
                    $peer->table('user_payout_accounts')->insert(['is_demo' => false, 'user_id' => $this->user->id, 'destination_type' => 'ewallet',
                        'provider' => 'Boost', 'account' => '6011111111' . $i, 'created_at' => now(), 'updated_at' => now()]);
                }
            },
            function () {
                app(CashOutService::class)->create($this->user, $this->input());

                return UserPayoutAccount::where('user_id', $this->user->id)->lockForUpdate()->count();
            },
        );
        $this->assertSame(5, $count);
    }

    public function test_saved_account_committed_during_lock_wait_is_reused_not_duplicated(): void
    {
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('user_payout_accounts')->insert(['is_demo' => false, 'user_id' => $this->user->id, 'destination_type' => 'ewallet',
                'provider' => 'GrabPay', 'account' => '60123456789', 'created_at' => now(), 'updated_at' => now()]),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
        );
        $this->assertNull($code);
    }

    public function test_saved_account_deleted_during_lock_wait_is_invalid(): void
    {
        $saved = $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'ewallet', 'provider' => 'Boost', 'account' => '60122222222']);
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('user_payout_accounts')->where('id', $saved->id)->delete(),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user,
                $this->input(['payout_account_id' => $saved->id, 'destination_type' => null, 'provider' => null, 'account' => null]))),
        );
        $this->assertSame('invalid_destination', $code);
    }

    // C50/X59: a rate saved while create waits must be seen; the old settings_version is then stale.
    public function test_settings_saved_during_lock_wait_reject_the_old_version(): void
    {
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('app_settings')->where('key', 'cash_out')->update(['version' => 2]),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
        );
        $this->assertSame('settings_changed', $code);
    }

    public function test_cash_out_closed_during_lock_wait_is_closed(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $closed = AppSetting::findOrFail('cash_out')->value;
        $closed['confirmed'] = false;
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('app_settings')->where('key', 'cash_out')->update(['value' => json_encode($closed), 'version' => 2]),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->create($this->user, $this->input())),
        );
        $this->assertSame('closed', $code);
    }

    public function test_delete_user_sees_request_committed_during_lock_wait(): void
    {
        $code = $this->afterStaleSnapshot(
            fn ($peer) => $peer->table('reward_redemptions')->insert($this->peerCashRow()),
            fn () => $this->cashOutError(fn () => app(CashOutService::class)->deleteUser($this->user)),
        );
        $this->assertSame('active_exists', $code);
    }

    public function test_voucher_history_excludes_cash_rows(): void
    {
        $this->cashRow();
        $this->realRedemption(['user_id' => $this->user->id, 'reward_name' => 'Voucher', 'points_spent' => 100]);
        $this->getJson('/api/user/reward-redemptions')->assertOk()
            ->assertJsonCount(1, 'redemptions.data')->assertJsonPath('redemptions.data.0.reward_name', 'Voucher');
    }

    public function test_delete_own_payout_account_only(): void
    {
        $own = $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '60123456789']);
        $other = $this->realPayoutAccount(['user_id' => $this->makeUser()->id, 'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '60123456789']);
        $this->getJson('/api/user/payout-accounts')->assertOk()->assertJsonCount(1, 'accounts');
        $this->deleteJson('/api/user/payout-accounts/' . $other->id)->assertNotFound();
        $this->deleteJson('/api/user/payout-accounts/' . $own->id)->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('user_payout_accounts', ['id' => $own->id]);
        $this->assertDatabaseHas('user_payout_accounts', ['id' => $other->id]);
    }

    public function test_retry_normalises_mobile_and_ignores_save_and_settings_version(): void
    {
        $input = $this->input();
        $id = $this->postJson('/api/user/redeem', $input)->assertCreated()->json('redemption.id');
        $this->postJson('/api/user/redeem', array_replace($input, ['account' => '+60 12 345 6789', 'save' => false, 'settings_version' => 0]))
            ->assertCreated()->assertJsonPath('redemption.id', $id);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_removed_saved_destination_retry_returns_original(): void
    {
        $saved = $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'bank',
            'provider' => 'maybank', 'bank_code' => 'maybank', 'account' => '701234564821']);
        $input = $this->input(['payout_account_id' => $saved->id, 'destination_type' => null, 'provider' => null, 'account' => null]);
        $id = $this->postJson('/api/user/redeem', $input)->assertCreated()->json('redemption.id');
        $this->assertSame($saved->id, RewardRedemption::findOrFail($id)->source_payout_account_id);
        $this->deleteJson('/api/user/payout-accounts/' . $saved->id)->assertOk();
        RewardRedemption::findOrFail($id)->update(['payout_status' => 'paid', 'paid_at' => now()]);
        $this->user->update(['total_points' => 0]);
        $settings = AppSetting::findOrFail('cash_out');
        $settings->update(['version' => 2, 'value' => array_replace($settings->value, ['confirmed' => false])]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->postJson('/api/user/redeem', $input)->assertCreated()->assertJsonPath('redemption.id', $id);
        $this->postJson('/api/user/redeem', array_replace($input, ['payout_account_id' => null,
            'destination_type' => 'bank', 'provider' => 'maybank', 'account' => '7012-3456 4821']))
            ->assertCreated()->assertJsonPath('redemption.id', $id);
        $this->postJson('/api/user/redeem', array_replace($input, ['points' => 600]))
            ->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->postJson('/api/user/redeem', array_replace($input, ['payout_account_id' => $saved->id + 1]))
            ->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->assertDatabaseCount('reward_redemptions', 1);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertDatabaseCount('user_payout_accounts', 0);
        $this->assertSame(0, (int) $this->user->fresh()->total_points);
    }

    public function test_saved_and_raw_destinations_produce_the_same_payload_hash(): void
    {
        $saved = $this->realPayoutAccount(['user_id' => $this->user->id, 'destination_type' => 'bank',
            'provider' => 'maybank', 'bank_code' => 'maybank', 'account' => '701234564821']);
        $id = $this->postJson('/api/user/redeem', $this->input(['payout_account_id' => $saved->id]))
            ->assertCreated()->json('redemption.id');
        $first = RewardRedemption::findOrFail($id);
        $first->update(['payout_status' => 'paid']);
        $rawId = $this->postJson('/api/user/redeem', $this->input(['destination_type' => 'bank',
            'provider' => 'maybank', 'account' => '7012-3456 4821']))->assertCreated()->json('redemption.id');
        $this->assertSame($first->create_payload_hash, RewardRedemption::findOrFail($rawId)->create_payload_hash);
    }

    public function test_integer_valued_json_points_retry_is_idempotent(): void
    {
        $input = $this->input(['points' => 500.0]);
        $id = $this->postJson('/api/user/redeem', $input)->assertCreated()->json('redemption.id');
        // Preserve the .0 on the wire; normal JSON encoding would turn it back into 500.
        $response = $this->call('POST', '/api/user/redeem', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode($input, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
        $response->assertCreated()->assertJsonPath('redemption.id', $id);
        $this->assertDatabaseCount('points_history', 1);
        $this->assertSame(9500, (int) $this->user->fresh()->total_points);
    }

    public function test_failure_after_all_writes_rolls_back_the_entire_request(): void
    {
        $this->app->instance(CashOutNotifier::class, new class extends CashOutNotifier {
            public function queueFor(RewardRedemption $redemption, string $event): void
            {
                throw new \RuntimeException('Queue insert failed');
            }
        });
        try {
            app(CashOutService::class)->create($this->user, $this->input());
            $this->fail('Expected the notification-queue write to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Queue insert failed', $e->getMessage());
        }
        $this->assertSame(10000, (int) $this->user->fresh()->total_points);
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('points_history', 0);
        $this->assertDatabaseCount('user_payout_accounts', 0);
    }

    public function test_transaction_idempotency_migration_supports_repeated_rollback(): void
    {
        $migration = require database_path('migrations/2026_11_11_000004_add_idempotency_key_to_transactions_table.php');
        $migration->down();
        $migration->up();
        $migration->down();
        $migration->up();
        $this->assertTrue(Schema::hasColumn('transactions', 'idempotency_key'));
        $this->assertTrue(Schema::hasIndex('transactions', 'transactions_session_idempotency_unique', 'unique'));
    }
}
