<?php

namespace App\Services\CashOut;

use App\Models\PointsHistory;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Models\UserPayoutAccount;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class CashOutService
{
    public function __construct(private CashOutSettings $settings, private CashOutNotifier $notifier) {}

    public function create(User $user, array $input): RewardRedemption
    {
        return DB::transaction(function () use ($user, $input) {
            // This must be the first query: create/refund/deletion share the same lock order.
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $operationId = is_string($input['operation_id'] ?? null) ? $input['operation_id'] : '';
            $existing = RewardRedemption::where('user_id', $lockedUser->id)->where('operation_id', $operationId)
                ->lockForUpdate()->first();
            if ($existing) {
                if (!$this->matchesExisting($existing, $input)) {
                    throw new CashOutException('operation_conflict', 409);
                }

                return $existing->setRelation('user', $lockedUser);
            }

            if (!$this->settings->isOpen()) {
                throw new CashOutException('closed');
            }
            $settings = $this->settings->get();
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
            if ($lockedUser->total_points < $points) {
                throw new CashOutException('insufficient_points');
            }
            if ($this->active($lockedUser)) {
                throw new CashOutException('active_exists');
            }

            // Convert the configured unit once; every subsequent money calculation uses integer sen.
            $amountSen = intdiv($points, $settings['points_per_unit']) * (int) round($settings['rm_per_unit'] * 100);
            $remaining = $this->remainingToday($lockedUser, $settings['daily_max_sen']);
            if ($amountSen > $remaining) {
                throw new CashOutException('daily_limit', payload: ['remaining_sen' => $remaining]);
            }

            [$destination, $sourceId] = $this->resolveDestination($lockedUser, $input);
            if (Validator::make($input, ['save' => 'sometimes|boolean'])->fails()) {
                throw new CashOutException('invalid_destination');
            }
            $save = (bool) ($input['save'] ?? true);

            $lockedUser->decrement('total_points', $points);
            $rm = intdiv($amountSen, 100) . '.' . str_pad((string) ($amountSen % 100), 2, '0', STR_PAD_LEFT);
            $redemption = RewardRedemption::create([
                'user_id' => $lockedUser->id, 'reward_name' => 'Cash Redemption', 'points_spent' => $points,
                'cash_amount_rm' => $rm, 'amount_sen' => $amountSen, 'payout_status' => 'pending',
                'payout_method' => 'manual', 'provenance' => 'live', 'destination_type' => $destination->type,
                'ewallet_provider' => $destination->provider, 'bank_code' => $destination->bankCode,
                'ewallet_account' => $destination->account, 'source_payout_account_id' => $sourceId,
                'operation_id' => $operationId, 'create_payload_hash' => $this->payloadHash($points, $destination),
                'rate_snapshot' => ['points_per_unit' => $settings['points_per_unit'], 'rm_per_unit' => $settings['rm_per_unit'], 'version' => $settings['version']],
                'user_name_snapshot' => $lockedUser->name, 'user_email_snapshot' => $lockedUser->email,
            ]);
            PointsHistory::create([
                'user_id' => $lockedUser->id, 'points_change' => -$points,
                'balance_after' => $lockedUser->total_points, 'type' => 'redeemed',
                'description' => __('messages.cash_out_received') . ' RM ' . $rm . ' (' . $destination->provider . ')',
            ]);
            $this->rememberDestination($lockedUser, $destination, $save);
            $this->notifier->queueFor($redemption, 'created');

            return $redemption->setRelation('user', $lockedUser);
        });
    }

    public function configFor(User $user): array
    {
        $settings = $this->settings->get();
        $active = $this->active($user);

        return [
            'open' => $this->settings->isOpen(),
            'settings' => array_intersect_key($settings, array_flip(['points_per_unit', 'rm_per_unit', 'min_points', 'daily_max_sen', 'version'])),
            'remaining_today_sen' => $this->remainingToday($user, $settings['daily_max_sen']),
            'active' => $active ? ['id' => $active->id, 'status' => $active->payout_status] : null,
            'ewallets' => config('payout.ewallets'), 'banks' => config('payout.banks'),
        ];
    }

    public function payoutAccounts(User $user): Collection
    {
        return UserPayoutAccount::where('user_id', $user->id)->orderByDesc('last_used_at')->orderByDesc('id')->get();
    }

    public function deletePayoutAccount(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            UserPayoutAccount::where('user_id', $user->id)->whereKey($id)->firstOrFail()->delete();
        });
    }

    public function history(User $user): Collection
    {
        return RewardRedemption::cashOut()->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    private function active(User $user): ?RewardRedemption
    {
        return RewardRedemption::cashOut()->where('user_id', $user->id)->whereIn('payout_status', ['pending', 'processing'])->first();
    }

    private function remainingToday(User $user, int $dailyMaxSen): int
    {
        $start = now('Asia/Kuala_Lumpur')->startOfDay();
        $total = RewardRedemption::cashOut()->where('user_id', $user->id)->where('provenance', 'live')
            ->whereIn('payout_status', ['pending', 'processing', 'paid'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addDay())->sum('amount_sen');

        return max(0, $dailyMaxSen - (int) $total);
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
            $saved = $sourceId === null ? null : UserPayoutAccount::where('user_id', $user->id)->whereKey($sourceId)->first();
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
        $account = UserPayoutAccount::where($identity)->first();
        if ($account) {
            $account->update(['last_used_at' => now()]);
        } elseif ($save && UserPayoutAccount::where('user_id', $user->id)->count() < 5) {
            UserPayoutAccount::create(array_merge($identity, ['bank_code' => $destination->bankCode, 'last_used_at' => now()]));
        }
    }
}
