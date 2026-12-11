<?php

namespace App\Services\CashOut;

use App\Models\PointsHistory;
use App\Models\AdminLog;
use App\Models\CashOutAction;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Services\DemoWallet;
use App\Services\DemoWalletException;
use App\Support\DemoRoleFlag;
use App\Support\RecordClass;
use App\Support\ReportingScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CashOutService
{
    // Manual real payments and simulated completions share the state machine.
    // Flagged processing requests can only use resolve (X19).
    private const ADMIN_TRANSITIONS = [
        'claim' => ['pending', false],
        'release' => ['processing', false],
        'needs_check' => ['processing', false],
        'paid' => ['processing', false],
        'reject' => ['pending', false],
        'resolve' => ['processing', true],
    ];

    public function __construct(private CashOutSettings $settings, private CashOutNotifier $notifier) {}

    private function deliverAfterResponse(int $redemptionId): void
    {
        DB::afterCommit(fn () => app()->terminating(fn () => $this->notifier->dispatch($redemptionId)));
    }

    public function create(User $user, array $input): RewardRedemption
    {
        return DB::transaction(function () use ($user, $input) {
            \App\Support\OpsPause::assertOpen();
            // Owner locks follow the operations admission barrier.
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (!$lockedUser->canEarnOrSpend()) {
                throw new CashOutException('invalid_request', 403, messageKey: 'messages.invalid_request');
            }
            // EnsureAccountActive ran before the lock wait; a suspension committed meanwhile must still win.
            if ($lockedUser->account_status === 'suspended') {
                throw new CashOutException('account_suspended', 403, messageKey: 'messages.account_suspended');
            }
            $operationId = is_string($input['operation_id'] ?? null) ? $input['operation_id'] : '';
            $existing = RewardRedemption::where('user_id', $lockedUser->id)->where('operation_id', $operationId)
                ->lockForUpdate()->first();
            if ($existing) {
                if (RecordClass::ofRedemption($existing) !== $this->currency($lockedUser) || !$this->matchesExisting($existing, $input)) {
                    throw new CashOutException('operation_conflict', 409);
                }

                return $existing->setRelation('user', $lockedUser);
            }

            $simulated = $lockedUser->isDemo();
            if ($simulated && !DemoRoleFlag::allows($lockedUser)) {
                throw new CashOutException('demo_role_disabled', 403, messageKey: 'messages.demo_role_disabled');
            }

            // C50/X59: current read of the settings row (lock order: user, then settings; admin saves
            // lock only the settings row), so a rate saved while waiting makes settings_version stale.
            $settings = $this->settings->get(lock: true);
            if (!$this->settings->isOpen($settings)) {
                throw new CashOutException('closed');
            }
            if ($this->integer($input['settings_version'] ?? null) !== $settings['version']) {
                throw new CashOutException('settings_changed', 409, ['settings' => $settings]);
            }

            $validated = Validator::make($input, ['operation_id' => 'required|uuid', 'points' => 'required|integer'])->validate();
            $points = (int) $validated['points'];
            if ($points < $settings['min_points']) {
                throw new CashOutException('min_points', messageParams: ['points' => $settings['min_points']]);
            }
            if ($points % $settings['points_per_unit'] !== 0) {
                throw new CashOutException('not_multiple', messageParams: ['n' => $settings['points_per_unit']]);
            }
            if (($simulated ? $lockedUser->demo_total_points : $lockedUser->total_points) < $points) {
                throw new CashOutException('insufficient_points');
            }
            if ($this->active($lockedUser, lock: true)) {
                throw new CashOutException('active_exists');
            }

            // Convert the configured unit once; every subsequent money calculation uses integer sen.
            $amountSen = intdiv($points, $settings['points_per_unit']) * (int) round($settings['rm_per_unit'] * 100);
            $remaining = $this->remainingToday($lockedUser, $settings['daily_max_sen'], lock: true);
            if ($amountSen > $remaining) {
                throw new CashOutException('daily_limit', payload: ['remaining_sen' => $remaining]);
            }

            [$destination, $sourceId] = $this->resolveDestination($lockedUser, $input);
            if (Validator::make($input, ['save' => 'sometimes|boolean'])->fails()) {
                throw new CashOutException('invalid_destination');
            }
            $save = (bool) ($input['save'] ?? true);

            if (!$simulated) $lockedUser->decrement('total_points', $points);
            $rm = intdiv($amountSen, 100) . '.' . str_pad((string) ($amountSen % 100), 2, '0', STR_PAD_LEFT);
            $redemption = new RewardRedemption([
                'user_id' => $lockedUser->id, 'reward_name' => 'Cash Redemption', 'points_spent' => $points,
                'cash_amount_rm' => $rm, 'amount_sen' => $amountSen, 'payout_status' => 'pending',
                'payout_method' => $simulated ? 'simulated' : 'manual', 'provenance' => 'live', 'destination_type' => $destination->type,
                'ewallet_provider' => $destination->provider, 'bank_code' => $destination->bankCode,
                'ewallet_account' => $destination->account, 'source_payout_account_id' => $sourceId,
                'operation_id' => $operationId, 'create_payload_hash' => $this->payloadHash($points, $destination),
                'rate_snapshot' => ['points_per_unit' => $settings['points_per_unit'], 'rm_per_unit' => $settings['rm_per_unit'], 'version' => $settings['version']],
                'user_name_snapshot' => $lockedUser->name, 'user_email_snapshot' => $lockedUser->email,
            ]);
            $redemption->forceFill(['is_demo' => $simulated])->save();
            if ($simulated) {
                try {
                    app(DemoWallet::class)->debit($lockedUser, $points, 'cashout:' . $operationId, 'cashout', $redemption->id);
                } catch (DemoWalletException $e) {
                    if ($e->errorCode === 'event_key_conflict') throw new CashOutException('operation_conflict', 409);
                    throw $e;
                }
                $lockedUser->refresh();
            } else {
                PointsHistory::create([
                    'user_id' => $lockedUser->id, 'points_change' => -$points,
                    'balance_after' => $lockedUser->total_points, 'type' => 'redeemed',
                    'description' => __('messages.cash_out_received') . ' RM ' . $rm . ' (' . $destination->provider . ')',
                ]);
            }
            $this->rememberDestination($lockedUser, $destination, $save);
            $this->notifier->queueFor($redemption, 'created');
            $this->deliverAfterResponse($redemption->id);

            return $redemption->setRelation('user', $lockedUser);
        });
    }

    public function configFor(User $user): array
    {
        $settings = $this->settings->get();
        $active = $this->active($user);

        return [
            'open' => $this->settings->isOpen() && (!$user->isDemo() || DemoRoleFlag::allows($user)),
            'simulated' => $user->isDemo(),
            'settings' => array_intersect_key($settings, array_flip(['points_per_unit', 'rm_per_unit', 'min_points', 'daily_max_sen', 'version'])),
            'remaining_today_sen' => $this->remainingToday($user, $settings['daily_max_sen']),
            'active' => $active ? ['id' => $active->id, 'status' => $active->payout_status, 'simulated' => RecordClass::simulatable($active)] : null,
            'ewallets' => config('payout.ewallets'), 'banks' => config('payout.banks'),
        ];
    }

    public function payoutAccounts(User $user): Collection
    {
        return ReportingScope::applyClass(UserPayoutAccount::where('user_id', $user->id), 'user_payout_accounts', $this->currency($user))
            ->orderByDesc('last_used_at')->orderByDesc('id')->get();
    }

    public function savePayoutAccount(User $user, array $input): UserPayoutAccount
    {
        return DB::transaction(function () use ($user, $input) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->account_status === 'suspended') {
                throw new CashOutException('account_suspended', 403, messageKey: 'messages.account_suspended');
            }
            // Only raw destination fields are accepted here, never another account's id.
            [$destination] = $this->resolveDestination($locked, array_intersect_key($input, array_flip(['destination_type', 'provider', 'account'])));
            $identity = ['user_id' => $locked->id, 'destination_type' => $destination->type,
                'provider' => $destination->bankCode ?? $destination->provider, 'account' => $destination->account];
            $existing = UserPayoutAccount::where($identity)->lockForUpdate()->first();
            if ($existing) {
                if (RecordClass::ofPayoutAccount($existing) !== $this->currency($locked)) throw new CashOutException('invalid_destination');
                return $existing;
            }
            if ($this->recipientQuery($locked)->lockForUpdate()->pluck('id')->count() >= 5) {
                throw new CashOutException('saved_account_limit');
            }
            $account = new UserPayoutAccount(array_merge($identity, ['bank_code' => $destination->bankCode, 'last_used_at' => now()]));
            $account->forceFill(['is_demo' => $locked->isDemo()])->save();
            return $account;
        });
    }

    public function deletePayoutAccount(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->recipientQuery($locked)->whereKey($id)->lockForUpdate()->firstOrFail()->delete();
        });
    }

    public function history(User $user, ?string $from = null, ?string $to = null): Collection
    {
        [$start, $end] = \App\Support\HistoryDateBounds::forMytDates($from, $to, 'legacy_myt');
        $query = ReportingScope::applyClass(RewardRedemption::cashOut()->where('user_id', $user->id), 'reward_redemptions', $this->currency($user));
        if ($start !== null) $query->where('reward_redemptions.created_at', '>=', $start);
        if ($end !== null) $query->where('reward_redemptions.created_at', '<', $end);
        return $query->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public function claim(RewardRedemption $r, User $admin, string $actionId): array
    {
        return $this->adminAction($r, $admin, $actionId, 'claim', []);
    }

    public function release(RewardRedemption $r, User $admin, string $actionId, string $claimToken): array
    {
        return $this->adminAction($r, $admin, $actionId, 'release', ['claim_token' => $claimToken]);
    }

    public function markNeedsCheck(RewardRedemption $r, User $admin, string $actionId, string $claimToken, ?string $note): array
    {
        return $this->adminAction($r, $admin, $actionId, 'needs_check', ['claim_token' => $claimToken, 'note' => $note === null ? null : trim($note)]);
    }

    public function markPaid(RewardRedemption $r, User $admin, string $actionId, string $claimToken, string $reference): array
    {
        return $this->adminAction($r, $admin, $actionId, 'paid', ['claim_token' => $claimToken, 'reference' => trim($reference)]);
    }

    public function reject(RewardRedemption $r, User $admin, string $actionId, string $reasonCode, ?string $reasonText): array
    {
        return $this->adminAction($r, $admin, $actionId, 'reject', ['reason_code' => $reasonCode,
            'reason_text' => $reasonText === null ? null : trim($reasonText)]);
    }

    public function resolve(RewardRedemption $r, User $admin, string $actionId, string $claimToken, string $resolution, ?string $reference): array
    {
        return $this->adminAction($r, $admin, $actionId, 'resolve', ['claim_token' => $claimToken,
            'resolution' => $resolution, 'reference' => $reference === null ? null : trim($reference)]);
    }

    public function resendNotifications(RewardRedemption $r, User $admin, string $actionId): array
    {
        return $this->adminAction($r, $admin, $actionId, 'resend', []);
    }

    public function deleteUser(User $user, ?callable $beforeDelete = null, ?User $actor = null): void
    {
        DB::transaction(function () use ($user, $beforeDelete, $actor) {
            // X79: an admin delete writes an audit row whose FK locks the actor. Lock target and actor together
            // up front in ascending id order, like adminAction(), so delete and admin actions cannot deadlock.
            $ids = array_values(array_unique(array_filter([$user->id, $actor?->id])));
            $users = User::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = $users->get($user->id) ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(User::class, [$user->id]);
            // Deletion must retain obligations in either currency (including legacy unresolved rows).
            if (RewardRedemption::cashOut()->where('user_id', $locked->id)->whereIn('payout_status', ['pending', 'processing'])->lockForUpdate()->first()) {
                throw new CashOutException('active_exists', messageKey: 'messages.cash_out_delete_active');
            }
            $this->assertNoHeldClaims($locked);
            $unresolved = DB::table('point_adjustment_operations')->whereNull('response_json')
                ->where(fn ($q) => $q->where('original_user_id', $locked->id)->orWhere('original_actor_id', $locked->id))
                ->orderBy('id')->lockForUpdate()->first();
            if ($unresolved) throw new CashOutException('point_operation_unresolved', 409, messageKey: 'messages.point_operation_unresolved');
            if ($beforeDelete) {
                $beforeDelete($locked);
            }
            // Point operations/notices and the real ledger detach via SET NULL; original IDs,
            // hashes/results, ledger IDs and durable audit snapshots remain available as proof.
            // Alert acknowledgements detach via SET NULL; acknowledged_actor_id and durable audit retain attribution.
            $locked->delete();
        });
    }

    /**
     * X41: an admin holding an In-transfer claim must not lose the account or admin access, or the request
     * can never be paid, released or reclaimed. Call with the claimant's row already locked for update.
     */
    public function assertNoHeldClaims(User $locked): void
    {
        $held = RewardRedemption::cashOut()->where('claimed_by', $locked->id)->where('payout_status', 'processing')
            ->lockForUpdate()->value('id');
        if ($held !== null) {
            throw new CashOutException('holds_claims');
        }
    }

    private function adminAction(RewardRedemption $original, User $admin, string $actionId, string $action, array $payload): array
    {
        abort_unless($admin->isAdminRole(), 403);
        $hash = hash('sha256', json_encode([$original->id, $admin->id, $action, $payload], JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($original, $admin, $actionId, $action, $payload, $hash) {
                // Owner identity is immutable; deletion is serialised on this same user row. The actor row is
                // locked too (X41) so deletion/demotion of a claimant is serialised with claims. Ascending id
                // order keeps two admin actions on each other's requests from deadlocking.
                $ids = array_values(array_unique(array_filter([$original->user_id, $admin->id])));
                $users = User::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $actor = $users->get($admin->id);
                abort_unless($actor && $actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
                $owner = $original->user_id === null ? null : $users->get($original->user_id);
                $r = RewardRedemption::cashOut()->whereKey($original->id)->lockForUpdate()->firstOrFail();
                $simulated = $r->payout_method === 'simulated' && RecordClass::simulatable($r);
                if (!$simulated && !($r->payout_method === 'manual' && RecordClass::payable($r))) {
                    throw new CashOutException('not_payable', 409);
                }
                $previous = CashOutAction::where('action_id', $actionId)->lockForUpdate()->first();
                if ($previous) {
                    if (!hash_equals($previous->payload_hash, $hash)) {
                        throw new CashOutException('operation_conflict', 409);
                    }

                    return $previous->result;
                }
                Validator::make(['action_id' => $actionId], ['action_id' => 'required|uuid'])->validate();
                if ($action !== 'resend') {
                    [$from, $flag] = self::ADMIN_TRANSITIONS[$action];
                    if ($r->payout_status !== $from || $r->needs_reconciliation !== $flag) {
                        $this->invalidState($r);
                    }
                }
                if (in_array($action, ['release', 'needs_check', 'paid', 'resolve'], true)) {
                    $token = $payload['claim_token'];
                    if (!$token || !$r->claim_token || !hash_equals($r->claim_token, $token) || (int) $r->claimed_by !== $admin->id) {
                        throw new CashOutException('stale_claim', 409);
                    }
                }
                if ($action === 'resolve') {
                    Validator::make($payload, ['resolution' => 'required|in:paid,release'])->validate();
                }
                $event = null;
                if ($action === 'claim') {
                    $r->fill(['payout_status' => 'processing', 'claimed_by' => $admin->id,
                        'claimed_at' => now(), 'claim_token' => (string) Str::uuid()]);
                } elseif ($action === 'needs_check') {
                    Validator::make($payload, ['note' => 'nullable|string|max:2000'])->validate();
                    $r->fill(['needs_reconciliation' => true, 'reconciliation_note' => $payload['note']]);
                } elseif ($action === 'release' || ($action === 'resolve' && $payload['resolution'] === 'release')) {
                    $r->fill(['payout_status' => 'pending', 'claimed_by' => null, 'claimed_at' => null,
                        'claim_token' => null, 'needs_reconciliation' => false, 'reconciliation_note' => null]);
                } elseif ($action === 'paid' || ($action === 'resolve' && $payload['resolution'] === 'paid')) {
                    if (!$simulated) Validator::make($payload, ['reference' => 'required|string|max:255'])->validate();
                    $r->fill(['payout_status' => 'paid', 'payout_reference' => $simulated ? 'SIM-' . $r->id : $payload['reference'], 'paid_at' => now(),
                        'paid_by' => $admin->id, 'needs_reconciliation' => false]);
                    $event = 'paid';
                } elseif ($action === 'reject') {
                    Validator::make($payload, ['reason_code' => 'required|in:not_registered,name_mismatch,other',
                        'reason_text' => 'nullable|required_if:reason_code,other|string|max:255'])->validate();
                    if (!$owner || (int) $r->user_id !== $owner->id || $r->refunded_at || $r->refund_points_history_id || $r->demo_refund_history_id) {
                        $this->invalidState($r);
                    }
                    if ($simulated) {
                        $history = app(DemoWallet::class)->refund($owner, (int) $r->points_spent, 'cashout-refund:' . $r->id, 'cashout', $r->id);
                        $r->forceFill(['demo_refund_history_id' => $history->id]);
                    } else {
                        $owner->increment('total_points', $r->points_spent);
                        $history = PointsHistory::create(['user_id' => $owner->id, 'type' => 'refund',
                            'points_change' => $r->points_spent, 'balance_after' => $owner->total_points,
                            'description' => __('messages.cash_out_refund', ['points' => $r->points_spent])]);
                        $r->fill(['refund_points_history_id' => $history->id]);
                    }
                    $r->fill(['payout_status' => 'rejected', 'reject_reason' => $payload['reason_code'] === 'other' ? $payload['reason_text'] : $payload['reason_code'],
                        'refunded_at' => now()]);
                    $event = 'rejected';
                }
                if ($action !== 'resend') $r->save();
                $result = ['id' => $r->id, 'simulated' => $simulated, 'status' => $r->payout_status,
                    'claim_token' => $r->payout_status === 'processing' && (int) $r->claimed_by === $admin->id ? $r->claim_token : null,
                    'needs_reconciliation' => $r->needs_reconciliation, 'payout_reference' => $r->payout_reference,
                    'reject_reason' => $r->reject_reason, 'paid_at' => $r->paid_at?->toIso8601String(),
                    'refunded_points' => $event === 'rejected' ? (int) $r->points_spent : 0];
                $record = CashOutAction::create(['redemption_id' => $r->id, 'action' => $action, 'action_id' => $actionId,
                    'payload_hash' => $hash, 'claim_token' => $payload['claim_token'] ?? $r->claim_token,
                    'actor_id' => $admin->id, 'result' => $result]);
                $auditPayload = $payload;
                unset($auditPayload['claim_token']);
                AdminLog::create(['admin_id' => $admin->id, 'action' => 'cash_out_' . $action,
                    'target_type' => 'reward_redemption', 'target_id' => $r->id,
                    'details' => json_encode(['message' => 'Cash-out ' . $action, 'action_id' => $actionId,
                        'payload' => $auditPayload, 'status' => $r->payout_status], JSON_THROW_ON_ERROR)]);
                if ($event) {
                    $this->notifier->queueFor($r, $event);
                    $this->deliverAfterResponse($r->id);
                } elseif ($action === 'resend') {
                    DB::afterCommit(fn () => $this->notifier->resend($r));
                }

                return $record->fresh()->result;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A globally reused action ID racing on another request must roll back its mutation.
            if (CashOutAction::where('action_id', $actionId)->exists()) {
                throw new CashOutException('operation_conflict', 409);
            }
            throw $e;
        }
    }

    private function invalidState(RewardRedemption $r): never
    {
        throw new CashOutException('invalid_state', 409, ['current_status' => $r->payout_status]);
    }

    public function adminQueue(string $status, int $perPage = 20, string $scope = 'real'): LengthAwarePaginator
    {
        $query = RewardRedemption::cashOut()->where('provenance', 'live')->with(['user:id,name', 'claimedBy:id,name', 'notifications']);
        ReportingScope::applyClass($query, 'reward_redemptions', $scope);
        match ($status) {
            'awaiting' => $query->where('payout_status', 'pending'),
            'in_transfer' => $query->where('payout_status', 'processing')->where('needs_reconciliation', false),
            'needs_check' => $query->where('payout_status', 'processing')->where('needs_reconciliation', true),
            default => $query->where('payout_status', $status),
        };
        $query->orderBy('created_at', $status === 'awaiting' ? 'asc' : 'desc')->orderBy('id', $status === 'awaiting' ? 'asc' : 'desc');

        return $query->paginate($perPage);
    }

    public function adminSummary(string $scope = 'real'): array
    {
        $live = RewardRedemption::cashOut()->where('provenance', 'live');
        ReportingScope::applyClass($live, 'reward_redemptions', $scope);
        $waiting = (clone $live)->where('payout_status', 'pending');
        $month = now('Asia/Kuala_Lumpur')->startOfMonth();
        $paid = (clone $live)->where('payout_status', 'paid')->where('paid_at', '>=', $month)->where('paid_at', '<', $month->copy()->addMonth());
        $overdue = 0;
        $now = now('Asia/Kuala_Lumpur');
        (clone $live)->whereIn('payout_status', ['pending', 'processing'])->select('id', 'created_at')
            ->chunkById(200, function ($rows) use (&$overdue, $now) {
                foreach ($rows as $row) {
                    if ($now->gt(DueDate::for($row->created_at))) {
                        $overdue++;
                    }
                }
            });

        return ['waiting_count' => (clone $waiting)->count(), 'waiting_sen' => (int) (clone $waiting)->sum('amount_sen'),
            'paid_month_count' => (clone $paid)->count(), 'paid_month_sen' => (int) (clone $paid)->sum('amount_sen'), 'overdue_count' => $overdue];
    }

    // X35: inside a write transaction pass lock: true. TiDB plain reads use the snapshot from transaction
    // start (before the user-lock wait), so invariants must use current (locking) reads.
    private function active(User $user, bool $lock = false): ?RewardRedemption
    {
        $query = $this->admissionQuery($user)->whereIn('payout_status', ['pending', 'processing']);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function remainingToday(User $user, int $dailyMaxSen, bool $lock = false): int
    {
        $start = now('Asia/Kuala_Lumpur')->startOfDay();
        $query = $this->admissionQuery($user)->where('provenance', 'live')
            ->whereIn('payout_status', ['pending', 'processing', 'paid'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addDay());
        // Read the current rows first, then sum, so the total never comes from the stale snapshot.
        $total = ($lock ? $query->lockForUpdate() : $query)->pluck('amount_sen')->sum();

        return max(0, $dailyMaxSen - (int) $total);
    }

    private function admissionQuery(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $query = RewardRedemption::cashOut()->where('user_id', $user->id);
        if ($user->isDemo()) return ReportingScope::redemptions($query, 'demo');

        // Unknown and quarantined obligations still consume the real admission budget.
        return $query->whereNot(fn ($q) => ReportingScope::redemptions($q, 'demo'));
    }

    private function matchesExisting(RewardRedemption $existing, array $input): bool
    {
        $points = $this->integer($input['points'] ?? null);
        if ($points === null || $points !== (int) $existing->points_spent) {
            return false;
        }
        if (isset($input['payout_account_id'])) {
            // X27: never resolve a saved row during replay; it may already have been removed.
            $id = $this->integer($input['payout_account_id']);

            return $id !== null && $existing->source_payout_account_id !== null && $id === $existing->source_payout_account_id;
        }
        if (!is_string($input['destination_type'] ?? null) || !is_string($input['provider'] ?? null) || !is_string($input['account'] ?? null)) {
            return false;
        }
        try {
            $destination = PayoutDestination::fromInput($input['destination_type'], $input['provider'], $input['account']);
        } catch (InvalidArgumentException) {
            // A different/malformed destination is an operation conflict, not a new validation attempt.
            return false;
        }

        return hash_equals($existing->create_payload_hash, $this->payloadHash($points, $destination));
    }

    private function integer(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value) && !is_float($value)) {
            return null;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }

    private function payloadHash(int $points, PayoutDestination $destination): string
    {
        return hash('sha256', json_encode([
            $points, $destination->type, $destination->bankCode ?? $destination->provider, $destination->account,
        ], JSON_THROW_ON_ERROR));
    }

    private function resolveDestination(User $user, array $input): array
    {
        $sourceId = null;
        if (isset($input['payout_account_id'])) {
            $sourceId = $this->integer($input['payout_account_id']);
            $saved = $sourceId === null ? null : $this->recipientQuery($user)->whereKey($sourceId)->lockForUpdate()->first();
            if (!$saved) {
                throw new CashOutException('invalid_destination');
            }
            $type = $saved->destination_type;
            $provider = $saved->bank_code ?? $saved->provider;
            $account = $saved->account;
        } else {
            $type = $input['destination_type'] ?? null;
            $provider = $input['provider'] ?? null;
            $account = $input['account'] ?? null;
            if (!is_string($type) || !is_string($provider) || !is_string($account)) {
                throw new CashOutException('invalid_destination');
            }
        }
        try {
            return [PayoutDestination::fromInput($type, $provider, $account), $sourceId];
        } catch (InvalidArgumentException $e) {
            throw new CashOutException('invalid_destination', messageKey: $e->getMessage());
        }
    }

    private function rememberDestination(User $user, PayoutDestination $destination, bool $save): void
    {
        $identity = ['user_id' => $user->id, 'destination_type' => $destination->type,
            'provider' => $destination->bankCode ?? $destination->provider, 'account' => $destination->account];
        $account = UserPayoutAccount::where($identity)->lockForUpdate()->first();
        if ($account) {
            if (RecordClass::ofPayoutAccount($account) === $this->currency($user)) $account->update(['last_used_at' => now()]);
        } elseif ($save && $this->recipientQuery($user)->lockForUpdate()->pluck('id')->count() < 5) {
            $account = new UserPayoutAccount(array_merge($identity, ['bank_code' => $destination->bankCode, 'last_used_at' => now()]));
            $account->forceFill(['is_demo' => $user->isDemo()])->save();
        }
    }

    private function currency(User $user): string
    {
        return $user->isDemo() ? 'demo' : 'real';
    }

    private function recipientQuery(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return ReportingScope::applyClass(UserPayoutAccount::where('user_id', $user->id), 'user_payout_accounts', $this->currency($user));
    }
}
