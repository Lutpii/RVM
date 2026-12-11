<?php

namespace App\Services;

use App\Models\AdminLog;
use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\SessionItem;
use App\Models\User;
use App\Models\UserPayoutAccount;
use App\Services\CashOut\CashOutException;
use App\Services\CashOut\CashOutService;
use App\Support\DemoRoleFlag;
use App\Support\OpsPause;
use App\Support\ReportingScope;
use App\Support\VoucherPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

final class AccountRoleService
{
    public function changeRole(User $actor, User $target, string $role): User
    {
        return DB::transaction(function () use ($actor, $target, $role) {
            OpsPause::assertOpen();
            // One ordered pass also locks the current active-admin set, so the
            // last-admin decision cannot come from a pre-wait snapshot.
            $users = User::where(function ($query) use ($actor, $target) {
                $query->whereIn('id', [$actor->id, $target->id])->orWhere(function ($admins) {
                    $admins->effectiveRole('admin')->where('account_status', 'active');
                });
            })->orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('id', $actor->id);
            $this->requireAdmin($actor);
            $target = $users->firstWhere('id', $target->id);
            if (!$target) throw new AccountRoleException('user_not_found', 404);
            $from = $target->effectiveRole();
            if (!in_array($role, ['user', 'admin', 'demo'], true) || $from === 'unknown'
                || ($from === 'demo' && $role === 'admin') || ($from === 'admin' && $role === 'demo')) {
                throw new AccountRoleException('role_change_not_allowed');
            }
            if ($from === $role) return $target;
            if ($role === 'demo' && !DemoRoleFlag::enabled()) {
                throw new AccountRoleException('demo_role_disabled', 403);
            }
            if ($from === 'admin') {
                $others = $users->filter(fn (User $user) => $user->id !== $target->id
                    && $user->isAdminRole() && $user->account_status === 'active');
                if ($others->isEmpty()) throw new AccountRoleException('last_admin');
                if ($actor->id === $target->id) throw new AccountRoleException('self_demotion');
                try {
                    app(CashOutService::class)->assertNoHeldClaims($target);
                } catch (CashOutException $e) {
                    if ($e->errorCode !== 'holds_claims') throw $e;
                    throw new AccountRoleException('held_claims');
                }
            }
            $currencyChanges = $from === 'demo' || $role === 'demo';
            if ($currencyChanges) {
                if ($from === 'user' && (int) $target->total_points !== 0) {
                    throw new AccountRoleException('role_change_points_not_zero');
                }
                $this->assertCurrencyChangeReady($target, $from === 'demo' ? 'demo' : 'real');
                // zero() owns every DEMO balance write and permits role cleanup
                // without requiring the demo-write flag to be enabled.
                app(DemoWallet::class)->zero($target, $actor, __('messages.account_role_changed'));
                UserPayoutAccount::where('user_id', $target->id)->delete();
            }
            // The wallet locked its own fresh instance; preserve its current balance.
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $target->forceFill(['account_role' => $role, 'role' => $role === 'admin' ? 'admin' : 'user'])->save();
            $target->tokens()->delete();
            QrSession::where('scanned_by', $target->id)->where('status', 'scanned')
                ->update(['status' => 'expired', 'expires_at' => now()]);
            $this->audit($actor, 'admin:'.$actor->id, 'account_role_changed', $target, ['from' => $from, 'to' => $role]);
            return $target;
        });
    }

    private function assertCurrencyChangeReady(User $target, string $class): void
    {
        $sessions = RecyclingSession::where('user_id', $target->id)->where(function ($query) {
            $query->where('status', 'active')->orWhere('ended_at', '>=', now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS));
        })->orderBy('id')->lockForUpdate()->get();
        if ($sessions->contains('status', 'active')) throw new AccountRoleException('role_change_active_session');
        $unfinished = SessionItem::whereIn('session_id', $sessions->modelKeys())->whereNotIn('status', ['credited', 'rejected'])
            ->orderBy('id')->lockForUpdate()->get(['id']);
        if ($unfinished->isNotEmpty()) throw new AccountRoleException('role_change_active_session');

        $requests = RewardRedemption::where('user_id', $target->id)->cashOut()->whereIn('payout_status', ['pending', 'processing']);
        ReportingScope::applyClass($requests, 'reward_redemptions', $class);
        if ($requests->orderBy('id')->lockForUpdate()->get(['id'])->isNotEmpty()) {
            throw new AccountRoleException('role_change_pending_request');
        }
        // Expired vouchers are forfeited and can no longer be fulfilled, so only active ones block.
        $vouchers = VoucherPolicy::applyActive(RewardRedemption::where('user_id', $target->id), VoucherPolicy::now());
        ReportingScope::applyClass($vouchers, 'reward_redemptions', $class);
        if ($vouchers->orderBy('id')->lockForUpdate()->get(['id'])->isNotEmpty()) {
            throw new AccountRoleException('role_change_unused_voucher');
        }
    }

    public function create(User $actor, array $input): User
    {
        return DB::transaction(function () use ($actor, $input) {
            OpsPause::assertOpen();
            $actor = User::whereKey($actor->id)->lockForUpdate()->first();
            $this->requireAdmin($actor);
            return $this->createLocked($input, $actor, 'admin:'.$actor->id);
        });
    }

    public function createSystem(string $runKey, array $input): User
    {
        return DB::transaction(function () use ($runKey, $input) {
            OpsPause::assertOpen();
            Validator::make(['run_key' => $runKey], ['run_key' => 'required|string|max:93'])->validate();
            $input['role'] = 'demo';
            return $this->createLocked($input, null, 'system:'.$runKey);
        });
    }

    private function createLocked(array $input, ?User $actor, string $principal): User
    {
        $data = Validator::make($input, [
            'name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20|unique:users,phone', 'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:user,admin,demo',
        ])->validate();
        if ($data['role'] === 'demo' && !DemoRoleFlag::enabled()) {
            throw new AccountRoleException('demo_role_disabled', 403);
        }
        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
            'password_hash' => Hash::make($data['password']), 'is_verified' => 1,
            'role' => $data['role'] === 'admin' ? 'admin' : 'user', 'total_points' => 0, 'account_status' => 'active']);
        $user->forceFill(['account_role' => $data['role'], 'must_change_password' => true])->save();
        $this->audit($actor, $principal, 'account_created', $user, ['role' => $data['role']]);
        return $user->refresh();
    }

    private function requireAdmin(?User $actor): void
    {
        if (!$actor || !$actor->isAdminRole() || $actor->account_status !== 'active') {
            throw new AccountRoleException('admin_required', 403);
        }
    }

    private function audit(?User $actor, string $principal, string $action, User $target, array $details): void
    {
        $details = ['user_id' => $target->id] + $details;
        DB::table('operational_audit_logs')->insert(['principal' => $principal, 'actor_id' => $actor?->id,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        if ($actor) {
            AdminLog::create(['admin_id' => $actor->id, 'action' => $action, 'target_type' => 'user',
                'target_id' => $target->id, 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
        }
    }
}
