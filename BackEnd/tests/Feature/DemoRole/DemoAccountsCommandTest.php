<?php

namespace Tests\Feature\DemoRole;

use App\Models\{AppSetting, CashOutNotification, PointsHistory, QrSession, RecyclingSession, RewardRedemption, RvmMachine, User, UserPayoutAccount};
use App\Services\CashOut\CashOutNotifier;
use App\Services\DemoDataGenerator;
use App\Services\DemoWallet;
use App\Services\DemoWalletException;
use App\Support\{DemoRoleFlag, OpsPause, RecordClass};
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class DemoAccountsCommandTest extends DemoMachineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['platform.booth_email' => 'booth@rvm.my', 'services.telegram.bot_token' => null,
            'services.telegram.admin_chat_id' => null]);
    }

    private function person(string $email, int $points = 0, string $role = 'user'): User
    {
        $u = new User(['name' => 'Person', 'email' => $email, 'role' => 'user', 'is_verified' => true,
            'password_hash' => bcrypt('password'), 'total_points' => $points]);
        $u->forceFill(['account_role' => $role === 'user' ? null : $role])->save();
        return $u;
    }

    private function cashout(User $u, array $extra = []): RewardRedemption
    {
        return RewardRedemption::create($extra + ['user_id' => $u->id, 'reward_name' => 'Cash Redemption',
            'points_spent' => 500, 'amount_sen' => 500, 'cash_amount_rm' => '5.00', 'payout_status' => 'pending',
            'payout_method' => 'manual', 'provenance' => 'live', 'destination_type' => 'bank', 'bank_code' => 'maybank',
            'ewallet_provider' => 'Maybank', 'ewallet_account' => '701234564821']);
    }

    private function voucher(User $u, array $extra = []): RewardRedemption
    {
        return RewardRedemption::create($extra + ['user_id' => $u->id, 'reward_name' => 'Coffee',
            'points_spent' => 300, 'voucher_code' => 'RVM-' . Str::upper(Str::random(8))]);
    }

    private function recipient(User $u): UserPayoutAccount
    {
        return UserPayoutAccount::create(['user_id' => $u->id, 'destination_type' => 'ewallet',
            'provider' => 'GrabPay', 'account' => '0123' . random_int(100000, 999999)]);
    }

    private function snapshot(): string
    {
        return json_encode([User::orderBy('id')->get(['id', 'role', 'account_role', 'total_points', 'demo_total_points', 'updated_at'])->toArray(),
            DB::table('demo_data_annotations')->count(), DB::table('demo_source_keys')->count(),
            UserPayoutAccount::count(), DB::table('personal_access_tokens')->count(),
            CashOutNotification::orderBy('id')->get(['id', 'status', 'suppressed_at'])->toArray(),
            AppSetting::orderBy('key')->get(['key', 'value'])->toArray()]);
    }

    public function test_list_is_read_only(): void
    {
        $booth = $this->person('booth@rvm.my');
        $gen = $this->person('visitor7' . DemoDataGenerator::EMAIL_SUFFIX);
        $kiosk = $this->person('kiosk.guest@gmail.com', 40);
        RecyclingSession::create(['session_code' => 'DEMO-' . Str::random(8), 'user_id' => $kiosk->id,
            'machine_id' => $this->machine(true)->id, 'status' => 'completed', 'start_points' => 0, 'started_at' => now()]);
        $this->person('normal@gmail.com', 10);
        $before = $this->snapshot();

        $this->artisan('rvm:demo-accounts')->assertSuccessful()
            ->expectsOutputToContain('b***@rvm.my')->expectsOutputToContain('v***@demo.rvm')
            ->expectsOutputToContain('k***@gmail.com')->doesntExpectOutputToContain('n***@gmail.com');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $u = $this->person('visitor1' . DemoDataGenerator::EMAIL_SUFFIX);
        $this->recipient($u);
        $u->createToken('phone');
        $r = $this->cashout($this->person('real@gmail.com'));
        $before = $this->snapshot();

        $this->artisan('rvm:demo-accounts', ['--annotate' => "redemption:{$r->id}", '--as' => 'real', '--reason' => 'Checked'])->assertSuccessful();
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true])->assertSuccessful();
        $this->artisan('rvm:demo-accounts', ['--convert' => (string) $u->id, '--manifest' => 'dry'])->assertSuccessful()
            ->expectsOutputToContain('DRY RUN');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_convert_refuses_open_obligations_and_sessions(): void
    {
        $active = $this->person('a@gmail.com');
        $this->makeSession($active, $this->machine());
        $requester = $this->person('b@gmail.com');
        $this->cashout($requester);
        $holder = $this->person('c@gmail.com');
        $this->voucher($holder);
        $clean = $this->person('d@gmail.com');

        $ids = implode(',', [$active->id, $requester->id, $holder->id, $clean->id]);
        $this->artisan('rvm:demo-accounts', ['--convert' => $ids, '--manifest' => 'm1', '--confirm' => true])
            ->expectsOutputToContain('role_change_active_session')->expectsOutputToContain('role_change_pending_request')
            ->expectsOutputToContain('role_change_unused_voucher');

        $this->assertSame(['user', 'user', 'user', 'demo'],
            array_map(fn ($u) => $u->fresh()->effectiveRole(), [$active, $requester, $holder, $clean]));
    }

    public function test_convert_freezes_legacy_points_annotates_and_revokes(): void
    {
        $u = $this->person('legacy@gmail.com', 480);
        $s = RecyclingSession::create(['session_code' => 'DEMO-' . Str::random(8), 'user_id' => $u->id,
            'machine_id' => $this->machine()->id, 'status' => 'completed', 'start_points' => 0, 'started_at' => now(), 'ended_at' => now()->subHour()]);
        DB::table('recycling_sessions')->where('id', $s->id)->update(['is_demo' => false]);
        $this->recipient($u);
        $u->createToken('phone');
        $qr = $this->qr($u, $this->machine(true));

        $this->artisan('rvm:demo-accounts', ['--convert' => (string) $u->id, '--manifest' => 'booth-2026', '--confirm' => true])->assertSuccessful();

        $u->refresh();
        $this->assertSame(['demo', 480, 0], [$u->effectiveRole(), (int) $u->total_points, (int) $u->demo_total_points]);
        $this->assertSame(0, UserPayoutAccount::where('user_id', $u->id)->count());
        $this->assertSame(0, $u->tokens()->count());
        $this->assertSame('expired', $qr->fresh()->status);
        $this->assertSame('demo', RecordClass::ofSession($s->fresh()));
        $manifest = DB::table('demo_data_annotations')->where('entity_type', 'account')->where('entity_id', $u->id)->sole();
        $reason = json_decode($manifest->reason, true);
        $this->assertSame('booth-2026', $reason['manifest']);
        $this->assertSame([$u->id], $reason['account_ids']);
        $this->assertStringStartsWith('system:cli:', $reason['approved_by']);
        $this->assertArrayHasKey('before', $reason['fingerprint']);
        $this->assertArrayHasKey('after', $reason['fingerprint']);
        $this->assertSame($reason['fingerprint']['before']['points_history'], $reason['fingerprint']['after']['points_history']);
    }

    public function test_annotate_appends_revision_for_real_and_deleted_owner_rows(): void
    {
        $r = $this->cashout($this->person('real@gmail.com'));
        $gone = $this->voucher($this->person('gone@gmail.com'));
        $goneId = $gone->id;
        $gone->delete();

        foreach (['real', 'quarantine'] as $as) {
            $this->artisan('rvm:demo-accounts', ['--annotate' => "redemption:{$r->id},redemption:{$goneId}", '--as' => $as,
                '--reason' => "Adi checked ($as)", '--confirm' => true])->assertSuccessful();
        }
        $rows = DB::table('demo_data_annotations')->where('entity_type', 'reward_redemptions')->orderBy('id')->get();
        $this->assertSame([[$r->id, 1, 'real'], [$goneId, 1, 'real'], [$r->id, 2, 'quarantine'], [$goneId, 2, 'quarantine']],
            $rows->map(fn ($a) => [(int) $a->entity_id, (int) $a->revision, $a->classification])->all());
        $this->assertSame('quarantine', RecordClass::ofRedemption($r->fresh()));
    }

    public function test_account_annotations_use_users_lookup_and_keep_account_revision_identity(): void
    {
        $existing = $this->person('checked@gmail.com');
        $deleted = $this->person('deleted@gmail.com');
        $deletedId = $deleted->id;
        $deleted->delete();

        foreach (['real', 'quarantine'] as $as) {
            $this->artisan('rvm:demo-accounts', ['--annotate' => "account:{$existing->id},account:{$deletedId}",
                '--as' => $as, '--reason' => 'Adi checked accounts', '--confirm' => true])->assertSuccessful();
        }
        $rows = DB::table('demo_data_annotations')->where('entity_type', 'account')->orderBy('id')->get();
        $this->assertSame([[$existing->id, 1, 'real'], [$deletedId, 1, 'real'],
            [$existing->id, 2, 'quarantine'], [$deletedId, 2, 'quarantine']],
            $rows->map(fn ($a) => [(int) $a->entity_id, (int) $a->revision, $a->classification])->all());
        $this->assertSame('user', $existing->fresh()->effectiveRole());
    }

    public function test_account_annotation_as_real_refuses_known_demo_accounts(): void
    {
        $demo = $this->person('demo@gmail.com', 0, 'demo');
        $this->artisan('rvm:demo-accounts', ['--annotate' => "account:{$demo->id}", '--as' => 'real',
            '--reason' => 'try', '--confirm' => true])->assertFailed()->expectsOutputToContain('demo evidence');
        $this->assertDatabaseCount('demo_data_annotations', 0);
    }

    public static function malformedAllowlists(): array
    {
        return array_map(fn ($value) => [$value], ['abc', '1,abc', '', '1,,2', '0', '-1', '1.5',
            '1,', '1,1', '999999999999999999999999999999']);
    }

    public function test_bare_enable_only_option_preserves_previous_allowlist(): void
    {
        $demo = $this->person('allowed@gmail.com', 0, 'demo');
        DemoRoleFlag::set(['enabled' => false, 'allow_user_ids' => [$demo->id]], null, 'test');
        $settings = AppSetting::where('key', 'demo_role')->firstOrFail()->getRawOriginal('value');
        $this->artisan('rvm:demo-accounts', ['--enable' => true, '--only' => null])->assertExitCode(2);
        $this->assertSame($settings, AppSetting::where('key', 'demo_role')->firstOrFail()->getRawOriginal('value'));
    }

    /** @dataProvider malformedAllowlists */
    public function test_invalid_enable_allowlist_preserves_previous_settings(string $only): void
    {
        $demo = $this->person('allowed@gmail.com', 0, 'demo');
        DemoRoleFlag::set(['enabled' => false, 'allow_user_ids' => [$demo->id], 'ticks_enabled' => false], null, 'test');
        $settings = AppSetting::where('key', 'demo_role')->firstOrFail()->getRawOriginal('value');
        $audits = DB::table('operational_audit_logs')->count();

        $this->artisan('rvm:demo-accounts', ['--enable' => true, '--only' => $only, '--ticks' => 'on'])->assertExitCode(2);

        $this->assertSame($settings, AppSetting::where('key', 'demo_role')->firstOrFail()->getRawOriginal('value'));
        $this->assertSame($audits, DB::table('operational_audit_logs')->count());
        $this->assertFalse(DemoRoleFlag::enabled());
    }

    public function test_annotate_real_refused_over_demo_evidence(): void
    {
        $u = $this->person('real@gmail.com');
        $simulated = $this->cashout($u, ['payout_method' => 'simulated']);
        $demoVoucher = $this->voucher($u, ['voucher_code' => 'DEMO-ABCDEFGH']);

        foreach ([$simulated, $demoVoucher] as $row) {
            $this->artisan('rvm:demo-accounts', ['--annotate' => "redemption:{$row->id}", '--as' => 'real',
                '--reason' => 'try', '--confirm' => true])->assertFailed()->expectsOutputToContain('demo evidence');
        }
        $this->assertSame(0, DB::table('demo_data_annotations')->count());
    }

    public function test_classify_legacy_dry_run_then_confirm(): void
    {
        $real = $this->person('real@gmail.com', 1000);
        $cash = $this->cashout($real);
        $voucher = $this->voucher($real);
        PointsHistory::create(['user_id' => $real->id, 'points_change' => -300, 'balance_after' => 700,
            'type' => 'redeemed', 'description' => 'Redeemed: Coffee']);
        $recipient = $this->recipient($real);
        $demoVoucher = $this->voucher($real, ['voucher_code' => 'DEMO-XYZXYZXY']);

        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true])->assertSuccessful()->expectsOutputToContain('DRY RUN');
        $this->assertSame(0, DB::table('demo_data_annotations')->count());

        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        $this->assertSame('real', RecordClass::ofRedemption($cash->fresh()));
        $this->assertSame('real', RecordClass::ofRedemption($voucher->fresh()));
        $this->assertSame('quarantine', RecordClass::ofPayoutAccount($recipient->fresh()));
        $this->assertSame('demo', RecordClass::ofRedemption($demoVoucher->fresh()));
        $reason = DB::table('demo_data_annotations')->where('entity_type', 'reward_redemptions')->where('entity_id', $cash->id)->value('reason');
        $this->assertStringContainsString('provenance live', $reason);
    }

    public function test_classify_legacy_without_real_evidence_quarantines(): void
    {
        $gen = $this->person('visitor3' . DemoDataGenerator::EMAIL_SUFFIX);
        $genCash = $this->cashout($gen);
        $real = $this->person('real@gmail.com');
        $noLedger = $this->voucher($real);                                   // no matching points_history debit
        $imported = $this->cashout($real, ['provenance' => 'demo_data']);     // not a live manual cash-out
        $booth = $this->person('booth@rvm.my');
        $boothRecipient = $this->recipient($booth);

        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful()
            ->expectsOutputToContain('quarantine');

        foreach ([$genCash, $noLedger, $imported] as $row) {
            $this->assertSame('quarantine', RecordClass::ofRedemption($row->fresh()));
        }
        $this->assertSame('quarantine', RecordClass::ofPayoutAccount($boothRecipient->fresh()));
    }

    public function test_legacy_recipient_requires_affirmative_origin_or_explicit_annotation(): void
    {
        $owner = $this->person('ordinary@gmail.com');
        $unknown = $this->recipient($owner);
        $reviewed = $this->recipient($owner);
        $this->artisan('rvm:demo-accounts', ['--annotate' => "recipient:{$reviewed->id}", '--as' => 'real',
            '--reason' => 'Owner confirmed this recipient was saved for real cash-outs', '--confirm' => true])->assertSuccessful();

        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();

        $this->assertSame('quarantine', RecordClass::ofPayoutAccount($unknown->fresh()));
        $this->assertSame('real', RecordClass::ofPayoutAccount($reviewed->fresh()));
        $this->assertSame(1, DB::table('demo_data_annotations')->where('entity_type', 'user_payout_accounts')
            ->where('entity_id', $reviewed->id)->count());
    }

    public function test_legacy_recipients_inherit_affirmative_real_cashout_evidence(): void
    {
        $recipients = [];
        foreach (['source', 'ewallet', 'bank', 'persisted', 'annotated', 'candidate-real'] as $kind) {
            $owner = $this->person($kind === 'candidate-real' ? 'booth@rvm.my' : "recipient-{$kind}@gmail.com");
            $bank = $kind === 'bank';
            $recipient = UserPayoutAccount::create(['user_id' => $owner->id,
                'destination_type' => $bank ? 'bank' : 'ewallet', 'provider' => $bank ? 'maybank' : 'GrabPay',
                'bank_code' => $bank ? 'maybank' : null, 'account' => $bank ? '701234564821' : '60123456789']);
            $cash = $this->cashout($owner, $kind === 'source' ? ['source_payout_account_id' => $recipient->id] : [
                'destination_type' => $recipient->destination_type, 'bank_code' => $recipient->bank_code,
                'ewallet_provider' => $bank ? 'Maybank' : 'GrabPay', 'ewallet_account' => $recipient->account]);
            if (in_array($kind, ['persisted', 'candidate-real'], true)) $cash->forceFill(['is_demo' => false])->save();
            if ($kind === 'annotated') {
                $this->artisan('rvm:demo-accounts', ['--annotate' => "redemption:{$cash->id}", '--as' => 'real',
                    '--reason' => 'Real origin verified', '--confirm' => true])->assertSuccessful();
            }
            $recipients[] = $recipient;
        }
        $before = $this->snapshot();
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true])->assertSuccessful();
        $this->assertSame($before, $this->snapshot());
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        foreach ($recipients as $recipient) {
            $this->assertSame('real', RecordClass::ofPayoutAccount($recipient->fresh()));
            $this->assertStringContainsString('redemption #', DB::table('demo_data_annotations')
                ->where('entity_type', 'user_payout_accounts')->where('entity_id', $recipient->id)->value('reason'));
        }
    }

    public function test_legacy_recipient_evidence_requires_same_owner_destination_and_real_origin(): void
    {
        $recipients = [];
        foreach (['other-owner', 'account', 'provider', 'type', 'bank', 'non-live', 'non-manual',
            'demo', 'quarantine', 'manifest', 'candidate'] as $kind) {
            $owner = $this->person($kind === 'candidate' ? 'booth@rvm.my' : "unproven-{$kind}@gmail.com");
            $recipient = UserPayoutAccount::create(['user_id' => $owner->id, 'destination_type' => 'ewallet',
                'provider' => 'GrabPay', 'account' => '60123456789']);
            $extra = ['destination_type' => 'ewallet', 'bank_code' => null,
                'ewallet_provider' => 'GrabPay', 'ewallet_account' => '60123456789'];
            if ($kind === 'other-owner') {
                $extra['source_payout_account_id'] = $recipient->id;
                $extra['user_id'] = $this->person('different@gmail.com')->id;
            }
            if ($kind === 'account') $extra['ewallet_account'] = '60198765432';
            if ($kind === 'provider') $extra['ewallet_provider'] = 'Boost';
            if ($kind === 'type') $extra['destination_type'] = 'bank';
            if ($kind === 'bank') {
                $recipient->update(['destination_type' => 'bank', 'bank_code' => 'maybank', 'provider' => 'maybank']);
                $extra = ['destination_type' => 'bank', 'bank_code' => 'cimb', 'ewallet_provider' => 'CIMB',
                    'ewallet_account' => '60123456789'];
            }
            if ($kind === 'non-live') $extra['provenance'] = 'demo_data';
            if ($kind === 'non-manual') $extra['payout_method'] = 'gateway';
            $cash = $this->cashout($owner, $extra);
            if ($kind === 'demo') $cash->forceFill(['is_demo' => true])->save();
            if ($kind === 'quarantine') {
                $this->artisan('rvm:demo-accounts', ['--annotate' => "redemption:{$cash->id}", '--as' => 'quarantine',
                    '--reason' => 'Unproven origin', '--confirm' => true])->assertSuccessful();
            }
            if ($kind === 'manifest') {
                $sources = app(\App\Services\DemoSources::class);
                $run = $sources->run('recipient-evidence', 'conversion', 0, now(), now());
                $source = $sources->reserve($run, 'recipient-evidence:cashout', 'reward_redemptions');
                $sources->attach($source, $cash->id);
            }
            $recipients[] = $recipient;
        }
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        foreach ($recipients as $recipient) {
            $this->assertSame('quarantine', RecordClass::ofPayoutAccount($recipient->fresh()));
        }
    }

    public function test_classify_legacy_suppresses_outbox_of_non_payable_rows(): void
    {
        Http::fake();
        $gen = $this->person('visitor4' . DemoDataGenerator::EMAIL_SUFFIX);
        $hold = $this->cashout($gen);
        $held = CashOutNotification::create(['redemption_id' => $hold->id, 'event' => 'created', 'channel' => 'email', 'step' => 'send', 'status' => 'pending']);
        $real = $this->cashout($this->person('real@gmail.com'));
        $kept = CashOutNotification::create(['redemption_id' => $real->id, 'event' => 'created', 'channel' => 'email', 'step' => 'send', 'status' => 'pending']);

        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        $held->refresh();
        $this->assertSame('pending', $held->status);
        $this->assertNotNull($held->suppressed_at);
        $this->assertNull($kept->fresh()->suppressed_at);

        $first = (string) $held->suppressed_at;
        $annotations = DB::table('demo_data_annotations')->count();
        $this->travel(5)->minutes();
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        $this->assertSame($first, (string) $held->fresh()->suppressed_at);
        $this->assertSame($annotations, DB::table('demo_data_annotations')->count());

        app(CashOutNotifier::class)->dispatch($hold->id);
        app(CashOutNotifier::class)->resend($hold->fresh());
        $this->assertSame(['pending', 0], [$held->fresh()->status, (int) $held->fresh()->attempts]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_annotate_real_recovers_only_unsent_suppressed_notices_and_audits_for_explicit_resend(): void
    {
        $cash = $this->cashout($this->person('visitor9' . DemoDataGenerator::EMAIL_SUFFIX), ['payout_status' => 'paid']);
        $notice = CashOutNotification::create(['redemption_id' => $cash->id, 'event' => 'paid',
            'channel' => 'email', 'step' => 'mail', 'status' => 'pending']);
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        $this->assertNotNull($notice->fresh()->suppressed_at);
        $others = [];
        foreach ([['failed', null], ['sent', now()], ['pending', now()], ['sent', null]] as $i => [$status, $sentAt]) {
            $other = CashOutNotification::create(['redemption_id' => $cash->id, 'event' => 'created',
                'channel' => 'email', 'step' => ['mail', 'send', 'edit', 'reply'][$i], 'status' => $status, 'sent_at' => $sentAt]);
            $other->forceFill(['suppressed_at' => now()])->save();
            $others[] = $other;
        }
        $otherCash = $this->cashout($this->person('visitor10' . DemoDataGenerator::EMAIL_SUFFIX));
        $foreign = CashOutNotification::create(['redemption_id' => $otherCash->id, 'event' => 'created',
            'channel' => 'email', 'step' => 'mail', 'status' => 'pending']);
        $foreign->forceFill(['suppressed_at' => now()])->save();
        $args = ['--annotate' => "redemption:{$cash->id}", '--as' => 'real', '--reason' => 'Adi verified live origin'];
        $this->artisan('rvm:demo-accounts', $args)->assertSuccessful();
        $this->assertNotNull($notice->fresh()->suppressed_at);
        $this->assertDatabaseCount('operational_audit_logs', 0);
        $this->artisan('rvm:demo-accounts', $args + ['--confirm' => true])->assertSuccessful();
        $this->assertNull($notice->fresh()->suppressed_at);
        $this->assertNull($others[0]->fresh()->suppressed_at);
        foreach (array_slice($others, 1) as $other) $this->assertNotNull($other->fresh()->suppressed_at);
        $this->assertNotNull($foreign->fresh()->suppressed_at);
        $this->assertSame('pending', $notice->fresh()->status);
        $this->assertSame(0, $notice->fresh()->attempts);
        $audit = DB::table('operational_audit_logs')->where('action', 'cash_out_notifications_unsuppressed')->sole();
        $details = json_decode($audit->details, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($cash->id, $details['redemption_id']);
        $this->assertSame([$notice->id, $others[0]->id], $details['notification_ids']);
        $this->assertSame('Adi verified live origin', $details['reason']);
        $this->assertStringStartsWith('system:cli:', $audit->principal);
        Mail::assertNothingSent();
        $this->artisan('rvm:demo-accounts', $args + ['--confirm' => true])->assertSuccessful();
        $this->assertDatabaseCount('operational_audit_logs', 1);
        app(CashOutNotifier::class)->resend($cash->fresh());
        $this->assertSame('sent', $notice->fresh()->status);
        Mail::assertSent(\App\Mail\CashOutPaidMail::class);
    }

    public function test_real_annotation_and_notice_recovery_roll_back_if_audit_fails(): void
    {
        $cash = $this->cashout($this->person('visitor11' . DemoDataGenerator::EMAIL_SUFFIX));
        $notice = CashOutNotification::create(['redemption_id' => $cash->id, 'event' => 'created',
            'channel' => 'email', 'step' => 'mail', 'status' => 'pending']);
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `operational_audit_logs`')) {
                throw new \RuntimeException('Audit write unavailable');
            }
        });
        $failure = null;
        try {
            \Illuminate\Support\Facades\Artisan::call('rvm:demo-accounts', ['--annotate' => "redemption:{$cash->id}",
                '--as' => 'real', '--reason' => 'Verified', '--confirm' => true]);
        } catch (\RuntimeException $e) {
            $failure = $e;
        }
        $this->assertNotNull($failure, 'Audit failure must abort the annotation and recovery');
        $this->assertSame('Audit write unavailable', $failure->getMessage());
        $this->assertSame('quarantine', RecordClass::ofRedemption($cash->fresh()));
        $this->assertNotNull($notice->fresh()->suppressed_at);
        $this->assertDatabaseCount('demo_data_annotations', 1);
        $this->assertDatabaseCount('operational_audit_logs', 0);
    }

    public function test_rollout_sequence_with_claimed_request_and_pending_legacy_notice(): void
    {
        $admin = $this->member('admin');
        $claimant = $this->person('claim@gmail.com');
        $claimed = $this->cashout($claimant, ['payout_status' => 'processing']);
        $claimed->forceFill(['claimed_by' => $admin->id, 'claimed_at' => now()])->save();
        $notice = CashOutNotification::create(['redemption_id' => $claimed->id, 'event' => 'created', 'channel' => 'email', 'step' => 'send', 'status' => 'pending']);
        $booth = $this->person('booth@rvm.my');

        OpsPause::set(true, null, 'system:cli:test');
        $this->artisan('rvm:demo-accounts', ['--classify-legacy' => true, '--confirm' => true])->assertSuccessful();
        $this->assertSame('real', RecordClass::ofRedemption($claimed->fresh()));
        $this->assertNull($notice->fresh()->suppressed_at);          // a payable notice still drains
        $this->artisan('rvm:demo-accounts', ['--convert' => "{$claimant->id},{$booth->id}", '--manifest' => 'rollout', '--confirm' => true])
            ->expectsOutputToContain('role_change_pending_request');
        OpsPause::set(false, null, 'system:cli:test');

        $this->assertFalse(OpsPause::active());
        $this->assertSame(['user', 'demo'], [$claimant->fresh()->effectiveRole(), $booth->fresh()->effectiveRole()]);
        $this->assertSame('processing', $claimed->fresh()->payout_status);
    }

    public function test_enable_only_limits_writers_and_never_enables_ticks(): void
    {
        DemoRoleFlag::set(['enabled' => false], null, 'system:cli:test');
        $a = $this->member('demo');
        $b = $this->member('demo');

        $this->artisan('rvm:demo-accounts', ['--enable' => true, '--only' => (string) $a->id])->assertSuccessful();

        $this->assertTrue(DemoRoleFlag::allows($a));
        $this->assertFalse(DemoRoleFlag::allows($b));
        $this->assertFalse(DemoRoleFlag::ticksEnabled());
        $this->assertFalse((bool) AppSetting::find('demo_role')->value['ticks_enabled']);
    }

    public function test_flag_commands_persist_settings_and_audit_rows(): void
    {
        $before = DB::table('operational_audit_logs')->where('action', 'demo_role_updated')->count();
        $this->artisan('rvm:demo-accounts', ['--enable' => true])->assertSuccessful();
        $this->artisan('rvm:demo-accounts', ['--ticks' => 'on'])->assertSuccessful();
        $this->assertTrue(DemoRoleFlag::ticksEnabled());
        $this->artisan('rvm:demo-accounts', ['--disable' => true])->assertSuccessful();
        $this->artisan('rvm:demo-accounts', ['--ticks' => 'maybe'])->assertFailed();

        $value = AppSetting::find('demo_role')->value;
        $this->assertSame([false, true], [(bool) $value['enabled'], (bool) $value['ticks_enabled']]);
        $logs = DB::table('operational_audit_logs')->where('action', 'demo_role_updated')->get()->slice($before);
        $this->assertCount(3, $logs);
        $this->assertTrue($logs->every(fn ($l) => str_starts_with($l->principal, 'system:cli:')));
    }

    public function test_disable_keeps_isolation_guards(): void
    {
        $u = $this->person('booth@rvm.my');
        $this->artisan('rvm:demo-accounts', ['--convert' => (string) $u->id, '--manifest' => 'iso', '--confirm' => true])->assertSuccessful();
        $this->artisan('rvm:demo-accounts', ['--disable' => true])->assertSuccessful();
        $u->refresh();
        $demoMachine = $this->machine(true);

        $this->start($u, $demoMachine)->assertStatus(403);                          // cannot start
        try {                                                                        // cannot earn
            app(DemoWallet::class)->credit($u, 5, 'item:iso', 'session_item', 1);
            $this->fail('DEMO credit must be refused while disabled');
        } catch (DemoWalletException $e) {
            $this->assertSame('demo_role_disabled', $e->errorCode);
        }
        Sanctum::actingAs($u);
        $this->postJson('/api/user/redeem', ['operation_id' => (string) Str::uuid(), 'points' => 500, 'settings_version' => 1,
            'destination_type' => 'ewallet', 'provider' => 'GrabPay', 'account' => '0123456789'])->assertStatus(403);
        $item = \App\Models\RewardItem::create(['name' => 'Coffee', 'points_cost' => 100, 'stock' => 5, 'is_active' => true]);
        $this->postJson("/api/user/reward-items/{$item->id}/redeem")->assertStatus(403);

        $normal = $this->member();
        Sanctum::actingAs($normal);
        $codes = collect($this->getJson('/api/machines')->assertOk()->json('machines') ?? $this->getJson('/api/machines')->json())
            ->pluck('machine_code');
        $this->assertNotContains($demoMachine->machine_code, $codes->all());
    }
}
