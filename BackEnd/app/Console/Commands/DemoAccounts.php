<?php

namespace App\Console\Commands;

use App\Models\{CashOutNotification, PointsHistory, QrSession, RecyclingSession, RewardRedemption, SessionItem, User, UserPayoutAccount};
use App\Services\AccountRoleException;
use App\Services\DemoDataGenerator;
use App\Services\DemoSources;
use App\Support\{DemoRoleFlag, RecordClass};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Plan v6 Task 11: the audited rollout tool for the demo role.
 * Read-only by default; every write needs --confirm. Classification and conversion also work while
 * operations are paused (the rollout runs them inside the pause), so they never call OpsPause::assertOpen.
 */
class DemoAccounts extends Command
{
    protected $signature = 'rvm:demo-accounts
        {--list : candidate accounts (default, read-only)}
        {--annotate= : entity:id[,entity:id] (redemption, recipient, session, transaction, account)}
        {--as= : demo|real|quarantine (with --annotate)}
        {--reason= : why (with --annotate)}
        {--classify-legacy : classify NULL redemptions and saved recipients}
        {--convert= : account ids to convert to demo (legacy policy)}
        {--manifest= : manifest name (with --convert)}
        {--enable : enable demo writes (never turns ticks on)}
        {--only= : with --enable: only these account ids may write}
        {--disable : disable demo writes}
        {--ticks= : on|off}
        {--confirm : apply the changes (otherwise a dry run)}';

    protected $description = 'Demo-role rollout: candidate list, annotations, legacy classification, audited conversion and flags';

    private const ENTITIES = ['redemption' => 'reward_redemptions', 'recipient' => 'user_payout_accounts',
        'session' => 'recycling_sessions', 'transaction' => 'transactions', 'account' => 'account'];

    public function handle(): int
    {
        if ($this->option('enable') || $this->option('disable') || $this->option('ticks') !== null) return $this->flags();
        if ($this->option('annotate') !== null) return $this->annotate();
        if ($this->option('classify-legacy')) return $this->classifyLegacy();
        if ($this->option('convert') !== null) return $this->convert();
        return $this->listCandidates();
    }

    private function principal(): string
    {
        return 'system:cli:' . (gethostname() ?: 'unknown');
    }

    private function confirmOrDryRun(): bool
    {
        if (!$this->option('confirm')) $this->warn('DRY RUN: nothing is written. Add --confirm to apply.');
        return (bool) $this->option('confirm');
    }

    // ---- evidence -------------------------------------------------------------------------

    private static function mask(?string $email): string
    {
        if (!$email || !str_contains($email, '@')) return '-';
        [$name, $domain] = explode('@', $email, 2);
        return mb_substr($name, 0, 1) . '***@' . $domain;
    }

    /** Why this account looks like a demo account (empty = no evidence). */
    private function accountEvidence(User $user): array
    {
        $evidence = [];
        if ($user->isDemo()) $evidence[] = 'role demo';
        if ($user->email && $user->email === config('platform.booth_email')) $evidence[] = 'booth email';
        if ($user->email && str_ends_with($user->email, DemoDataGenerator::EMAIL_SUFFIX)) $evidence[] = 'generator suffix';
        $demoCodes = RecyclingSession::where('user_id', $user->id)->where('session_code', 'like', 'DEMO-%')->count();
        if ($demoCodes) $evidence[] = "{$demoCodes} DEMO session code(s)";
        $demoSessions = RecyclingSession::where('user_id', $user->id)->where('is_demo', true)->count();
        if ($demoSessions) $evidence[] = "{$demoSessions} demo-machine session(s)";
        $platform = DB::table('compactor_batches')->where('user_id', $user->id)->count()
            + DB::table('composter_deposits')->where('user_id', $user->id)->count();
        if ($platform) $evidence[] = "{$platform} platform row(s)";
        if (DB::table('demo_source_keys')->where('entity_type', 'users')->where('entity_id', $user->id)->exists()) $evidence[] = 'generator source key';
        return $evidence;
    }

    private static function inManifest(string $table, int $id): bool
    {
        return DB::table('demo_source_keys')->where('entity_type', $table)->where('entity_id', $id)->exists();
    }

    /** Known demo evidence on the row itself (RecordClass rule 1); annotations are not evidence. */
    private function rowDemoEvidence(string $table, int $id): ?string
    {
        // Account is the durable annotation identity; its live row is in users.
        if ($table === 'account') {
            if (self::inManifest('users', $id)) return 'listed in a demo manifest';
            return User::find($id)?->isDemo() ? 'account role demo' : null;
        }
        if (self::inManifest($table, $id)) return 'listed in a demo manifest';
        $row = DB::table($table)->where('id', $id)->first();
        if (!$row) return null;
        return match ($table) {
            'reward_redemptions' => ($row->is_demo ?? null) ? 'is_demo = true'
                : (($row->payout_method ?? null) === 'simulated' ? 'payout_method simulated'
                : (str_starts_with((string) ($row->voucher_code ?? ''), 'DEMO-') ? 'DEMO- voucher code' : null)),
            'recycling_sessions' => ($row->is_demo ?? null) ? 'is_demo = true'
                : (str_starts_with((string) $row->session_code, 'DEMO-') ? 'DEMO- session code' : null),
            'transactions' => ($row->is_demo ?? null) ? 'is_demo = true'
                : ($row->session_id && $this->rowDemoEvidence('recycling_sessions', (int) $row->session_id) ? 'demo session' : null),
            'user_payout_accounts' => ($row->is_demo ?? null) ? 'is_demo = true' : null,
            default => null,
        };
    }

    private function annotateRow(string $table, int $id, string $class, string $reason): void
    {
        $revision = (int) DB::table('demo_data_annotations')->where('entity_type', $table)->where('entity_id', $id)
            ->lockForUpdate()->max('revision');
        DB::table('demo_data_annotations')->insert(['entity_type' => $table, 'entity_id' => $id, 'revision' => $revision + 1,
            'classification' => $class, 'reason' => $reason, 'actor_id' => null, 'created_at' => now()]);
    }

    // ---- --list ------------------------------------------------------------------------------

    private function listCandidates(): int
    {
        $rows = [];
        User::orderBy('id')->chunkById(200, function ($users) use (&$rows) {
            foreach ($users as $user) {
                $evidence = $this->accountEvidence($user);
                if (!$evidence) continue;
                $open = RewardRedemption::where('user_id', $user->id)->cashOut()->whereIn('payout_status', ['pending', 'processing'])->get();
                $vouchers = RewardRedemption::where('user_id', $user->id)->whereNull('ewallet_provider')
                    ->whereNotNull('voucher_code')->whereNull('used_at')->count();
                $rows[] = [$user->id, self::mask($user->email), $user->effectiveRole(), (int) $user->total_points,
                    $open->filter(fn ($r) => RecordClass::ofRedemption($r) !== 'demo')->count(),
                    $open->filter(fn ($r) => RecordClass::ofRedemption($r) === 'demo')->count(),
                    $vouchers, implode('; ', $evidence)];
            }
        });
        $this->table(['id', 'email', 'role', 'real points', 'open real req.', 'open simulated req.', 'unused vouchers', 'evidence'], $rows);
        $this->line(count($rows) . ' candidate account(s). Read-only: nothing was changed.');
        return self::SUCCESS;
    }

    // ---- --annotate ----------------------------------------------------------------------------

    private function annotate(): int
    {
        $as = (string) $this->option('as');
        $reason = trim((string) $this->option('reason'));
        if (!in_array($as, ['demo', 'real', 'quarantine'], true)) { $this->error('--as must be demo, real or quarantine'); return self::INVALID; }
        if ($reason === '') { $this->error('--reason is required'); return self::INVALID; }
        $targets = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('annotate')))) as $spec) {
            [$entity, $id] = array_pad(explode(':', $spec, 2), 2, null);
            $table = self::ENTITIES[$entity] ?? (in_array($entity, self::ENTITIES, true) ? $entity : null);
            if (!$table || !ctype_digit((string) $id)) { $this->error("invalid target: {$spec}"); return self::INVALID; }
            $targets[] = [$table, (int) $id];
        }
        if ($as === 'real') {
            $blocked = [];
            foreach ($targets as [$table, $id]) {
                if ($why = $this->rowDemoEvidence($table, $id)) $blocked[] = "{$table}:{$id} ({$why})";
            }
            if ($blocked) {
                $this->error('Refused: --as=real over known demo evidence: ' . implode(', ', $blocked));
                return self::FAILURE;
            }
        }
        foreach ($targets as [$table, $id]) $this->line("{$table}:{$id} -> {$as}");
        if (!$this->confirmOrDryRun()) return self::SUCCESS;
        DB::transaction(function () use ($targets, $as, $reason) {
            foreach ($targets as [$table, $id]) {
                // Serialize recovery with dispatch/resend: redemption, then its outbox rows.
                $redemption = $table === 'reward_redemptions'
                    ? RewardRedemption::whereKey($id)->lockForUpdate()->first() : null;
                $this->annotateRow($table, $id, $as, $reason . ' [' . $this->principal() . ']');
                if ($as === 'real' && $redemption && RecordClass::payable($redemption)) {
                    $this->restoreRealNotices($redemption, $reason);
                }
            }
        });
        $this->info(count($targets) . ' annotation revision(s) written.');
        return self::SUCCESS;
    }

    private function restoreRealNotices(RewardRedemption $redemption, string $reason): void
    {
        $notices = $redemption->notifications()->whereNotNull('suppressed_at')->whereNull('sent_at')
            ->whereIn('status', ['pending', 'failed'])->orderBy('id')->lockForUpdate()->get();
        if ($notices->isEmpty()) return;
        $before = $notices->mapWithKeys(fn ($notice) => [$notice->id => $notice->suppressed_at])->all();
        foreach ($notices as $notice) $notice->forceFill(['suppressed_at' => null])->save();
        DB::table('operational_audit_logs')->insert(['principal' => $this->principal(), 'actor_id' => null,
            'action' => 'cash_out_notifications_unsuppressed', 'created_at' => now(),
            'details' => json_encode(['redemption_id' => $redemption->id, 'notification_ids' => $notices->modelKeys(),
                'before_suppressed_at' => $before, 'after_suppressed_at' => null, 'reason' => $reason], JSON_THROW_ON_ERROR)]);
    }

    // ---- --classify-legacy ---------------------------------------------------------------------

    /** [class, reason] for one legacy (is_demo NULL) row. */
    private function decide(string $table, $row, array $realRedemptionIds = []): array
    {
        if ($why = $this->rowDemoEvidence($table, (int) $row->id)) return ['demo', "demo evidence: {$why}"];
        $owner = User::find($row->user_id);
        if (!$owner) return ['quarantine', 'owner account no longer exists'];
        if ($table === 'user_payout_accounts') {
            $redemptions = RewardRedemption::cashOut()->where('user_id', $owner->id)
                ->where('provenance', 'live')->where('payout_method', 'manual')
                ->where(function ($q) use ($row) {
                    $q->where('source_payout_account_id', $row->id)->orWhere(function ($q) use ($row) {
                        $q->where('destination_type', $row->destination_type)->where('bank_code', $row->bank_code)
                            ->where('ewallet_account', $row->account);
                        if ($row->destination_type === 'ewallet') $q->where('ewallet_provider', $row->provider);
                    });
                })->orderBy('id')->get();
            foreach ($redemptions as $redemption) {
                $class = RecordClass::ofRedemption($redemption);
                // Include the real decisions from this dry run, before their annotations are written.
                if ($class === 'real' || ($class === 'unresolved' && in_array($redemption->id, $realRedemptionIds, true))) {
                    return ['real', "affirmative real-origin redemption #{$redemption->id}; provenance live; payout_method manual; same owner and recipient or destination"];
                }
            }
            return ['quarantine', 'saved recipient without affirmative real-origin evidence; review with --annotate'];
        }
        if ($evidence = $this->accountEvidence($owner)) return ['quarantine', 'owner is a demo candidate: ' . implode('; ', $evidence)];
        $real = ['owner is not a candidate, booth or generator account', 'owner has no demo-machine session'];
        if ($row->ewallet_provider !== null) {                        // cash-out
            if ($row->provenance === 'live' && $row->payout_method === 'manual') {
                return ['real', implode('; ', [...$real, 'provenance live', 'payout_method manual'])];
            }
            return ['quarantine', "cash-out without real-origin evidence (provenance {$row->provenance}, payout_method {$row->payout_method})"];
        }
        $debit = PointsHistory::where('user_id', $owner->id)->where('type', 'redeemed')
            ->where('points_change', -(int) $row->points_spent)
            ->whereBetween('created_at', [$row->created_at->copy()->subMinutes(2), $row->created_at->copy()->addMinutes(2)])
            ->orderBy('id')->first();
        return $debit ? ['real', implode('; ', [...$real, "matching real points_history debit #{$debit->id}"])]
            : ['quarantine', 'voucher without a matching real points_history debit'];
    }

    private function classifyLegacy(): int
    {
        $annotated = fn (string $table) => DB::table('demo_data_annotations')->where('entity_type', $table)->pluck('entity_id')->map(fn ($id) => (int) $id)->all();
        $decisions = [];
        $realRedemptionIds = [];
        foreach ([['reward_redemptions', RewardRedemption::class], ['user_payout_accounts', UserPayoutAccount::class]] as [$table, $model]) {
            $skip = $annotated($table);
            foreach ($model::whereNull('is_demo')->orderBy('id')->get() as $row) {
                if (in_array((int) $row->id, $skip, true)) continue;      // Adi's annotations and earlier runs win
                [$class, $reason] = $this->decide($table, $row, $realRedemptionIds);
                $decisions[] = [$table, (int) $row->id, $class, $reason];
                if ($table === 'reward_redemptions' && $class === 'real') $realRedemptionIds[] = (int) $row->id;
            }
        }
        $this->table(['entity', 'id', 'class', 'evidence'], $decisions);
        $review = array_filter($decisions, fn ($d) => $d[2] === 'quarantine');
        if ($review) $this->warn(count($review) . ' row(s) set to quarantine: review them with --annotate.');
        if (!$this->confirmOrDryRun()) return self::SUCCESS;

        $suppressed = DB::transaction(function () use ($decisions) {
            foreach ($decisions as [$table, $id, $class, $reason]) {
                $this->annotateRow($table, $id, $class, "classify-legacy: {$reason} [" . $this->principal() . ']');
            }
            // Pending outbox rows of non-payable redemptions are suppressed (status stays pending; idempotent).
            $count = 0;
            CashOutNotification::with('redemption')->where('status', 'pending')->whereNull('suppressed_at')
                ->orderBy('id')->lockForUpdate()->get()->each(function ($n) use (&$count) {
                    if ($n->redemption && RecordClass::payable($n->redemption)) return;
                    $n->forceFill(['suppressed_at' => now()])->save();
                    $count++;
                });
            return $count;
        });
        $this->info(count($decisions) . " annotation(s) written, {$suppressed} pending notice(s) suppressed.");
        return self::SUCCESS;
    }

    // ---- --convert -----------------------------------------------------------------------------

    private function fingerprint(User $user): array
    {
        $hash = fn ($rows) => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        return [
            'total_points' => (int) $user->total_points, 'demo_total_points' => (int) $user->demo_total_points,
            'points_history' => $hash(PointsHistory::where('user_id', $user->id)->orderBy('id')->get(['id', 'points_change', 'balance_after', 'type'])->toArray()),
            'demo_points_history' => $hash(DB::table('demo_points_history')->where('user_id', $user->id)->orderBy('id')->get(['id', 'points_change', 'balance_after'])->toArray()),
            'redemptions' => $hash(RewardRedemption::where('user_id', $user->id)->orderBy('id')->get(['id', 'points_spent', 'payout_status', 'used_at'])->toArray()),
        ];
    }

    /** Refuses like AccountRoleService for a legacy account: anything not certainly demo blocks. */
    private function assertConvertible(User $user): void
    {
        if ($user->isDemo()) throw new AccountRoleException('already_demo');
        if ($user->effectiveRole() !== 'user') throw new AccountRoleException('role_change_not_allowed');
        $sessions = RecyclingSession::where('user_id', $user->id)->where(function ($q) {
            $q->where('status', 'active')->orWhere('ended_at', '>=', now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS));
        })->orderBy('id')->lockForUpdate()->get();
        if ($sessions->contains('status', 'active')
            || SessionItem::whereIn('session_id', $sessions->modelKeys())->whereNotIn('status', ['credited', 'rejected'])->lockForUpdate()->exists()) {
            throw new AccountRoleException('role_change_active_session');
        }
        $requests = RewardRedemption::where('user_id', $user->id)->cashOut()->whereIn('payout_status', ['pending', 'processing'])
            ->orderBy('id')->lockForUpdate()->get();
        if ($requests->contains(fn ($r) => RecordClass::ofRedemption($r) !== 'demo')) throw new AccountRoleException('role_change_pending_request');
        $vouchers = RewardRedemption::where('user_id', $user->id)->whereNull('ewallet_provider')->whereNotNull('voucher_code')
            ->whereNull('used_at')->orderBy('id')->lockForUpdate()->get();
        if ($vouchers->contains(fn ($r) => RecordClass::ofRedemption($r) !== 'demo')) throw new AccountRoleException('role_change_unused_voucher');
    }

    private function convert(): int
    {
        $manifest = trim((string) $this->option('manifest'));
        $ids = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $this->option('convert')), 'ctype_digit'))));
        if ($manifest === '' || !$ids) { $this->error('--convert needs account ids and --manifest=<name>'); return self::INVALID; }
        $confirm = $this->confirmOrDryRun();
        $refused = 0;
        foreach ($ids as $id) {
            try {
                $summary = DB::transaction(function () use ($id, $ids, $manifest, $confirm) {
                    $user = User::whereKey($id)->lockForUpdate()->first();
                    if (!$user) throw new AccountRoleException('user_not_found');
                    $this->assertConvertible($user);
                    $sessions = RecyclingSession::where('user_id', $id)->where(fn ($q) => $q->where('is_demo', true)
                        ->orWhere('session_code', 'like', 'DEMO-%'))->pluck('id')->all();
                    $rows = [...array_map(fn ($s) => ['recycling_sessions', $s], $sessions),
                        ...array_map(fn ($t) => ['transactions', $t], DB::table('transactions')->whereIn('session_id', $sessions)->pluck('id')->all()),
                        ...array_map(fn ($r) => ['reward_redemptions', $r], RewardRedemption::where('user_id', $id)
                            ->where(fn ($q) => $q->where('payout_method', 'simulated')->orWhere('voucher_code', 'like', 'DEMO-%'))->pluck('id')->all())];
                    $recipients = UserPayoutAccount::where('user_id', $id)->count();
                    $tokens = $user->tokens()->count();
                    $line = "account {$id}: role user -> demo, real points {$user->total_points} frozen, {$recipients} saved recipient(s) deleted, "
                        . "{$tokens} token(s) revoked, " . count($rows) . ' demo row(s) annotated';
                    if (!$confirm) return $line;

                    $before = $this->fingerprint($user);
                    UserPayoutAccount::where('user_id', $id)->delete();
                    $user->forceFill(['account_role' => 'demo', 'role' => 'user'])->save();
                    $user->tokens()->delete();
                    QrSession::where('scanned_by', $id)->where('status', 'scanned')->update(['status' => 'expired', 'expires_at' => now()]);
                    $sources = app(DemoSources::class);
                    $runId = $sources->run("manifest:{$manifest}", 'conversion', 0, now(), now());
                    foreach ($rows as [$table, $rowId]) {
                        if ($source = $sources->reserve($runId, "manifest:{$manifest}:{$table}:{$rowId}", $table)) $sources->attach($source, $rowId);
                        $this->annotateRow($table, $rowId, 'demo', "conversion manifest {$manifest} [" . $this->principal() . ']');
                    }
                    $after = $this->fingerprint($user->fresh());
                    $this->annotateRow('account', $id, 'demo', json_encode(['manifest' => $manifest, 'approved_by' => $this->principal(),
                        'approved_at' => now()->toIso8601String(), 'account_ids' => $ids,
                        'fingerprint' => ['before' => $before, 'after' => $after]], JSON_THROW_ON_ERROR));
                    DB::table('operational_audit_logs')->insert(['principal' => $this->principal(), 'actor_id' => null,
                        'action' => 'demo_account_converted', 'created_at' => now(),
                        'details' => json_encode(['user_id' => $id, 'manifest' => $manifest], JSON_THROW_ON_ERROR)]);
                    return $line;
                });
                $this->line(($confirm ? 'converted ' : 'DRY RUN would convert ') . $summary);
            } catch (AccountRoleException $e) {
                $refused++;
                $this->warn("skip account {$id}: {$e->errorCode}");
            }
        }
        return $refused ? self::FAILURE : self::SUCCESS;
    }

    // ---- flags ---------------------------------------------------------------------------------

    private function flags(): int
    {
        $changes = [];
        if ($this->option('enable') && $this->option('disable')) { $this->error('use --enable or --disable, not both'); return self::INVALID; }
        if ($this->option('enable')) {
            $only = [];
            if ($this->input->hasParameterOption('--only')) {
                foreach (explode(',', (string) $this->option('only')) as $value) {
                    $value = trim($value);
                    $id = (int) $value;
                    if (!ctype_digit($value) || $id < 1 || (string) $id !== ltrim($value, '0') || in_array($id, $only, true)) {
                        $this->error('--only must be a comma-separated list of distinct positive account IDs.');
                        return self::INVALID;
                    }
                    $only[] = $id;
                }
            }
            $changes += ['enabled' => true, 'allow_user_ids' => $only];       // --enable never turns ticks on
        }
        if ($this->option('disable')) $changes['enabled'] = false;
        if (($ticks = $this->option('ticks')) !== null) {
            if (!in_array($ticks, ['on', 'off'], true)) { $this->error('--ticks must be on or off'); return self::FAILURE; }
            $changes['ticks_enabled'] = $ticks === 'on';
        }
        DemoRoleFlag::set($changes, null, $this->principal());
        $this->info('demo_role settings updated: ' . json_encode($changes, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
