<?php

namespace App\Http\Controllers;

use App\Models\RewardRedemption;
use App\Support\RecordClass;
use App\Support\FinishesEarly;
use App\Models\UserPayoutAccount;
use App\Services\CashOut\CashOutException;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\DueDate;
use App\Services\CashOut\PayoutDestination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CashOutController extends Controller
{
    public function __construct()
    {
        $this->middleware(function (Request $request, $next) {
            if ($request->attributes->get('via_kiosk_token')) {
                return response()->json(['success' => false, 'message' => __('messages.redeem_own_account_only')], 403);
            }

            return $next($request);
        });
    }

    public function config(Request $request, CashOutService $service): JsonResponse
    {
        return response()->json($service->configFor($request->user()));
    }

    public function store(Request $request, CashOutService $service): JsonResponse
    {
        try {
            // Validation is inside create, after the locked operation lookup/replay check.
            $redemption = $service->create($request->user(), $request->all());
        } catch (CashOutException $e) {
            return response()->json(array_merge(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->payload), $e->httpStatus);
        }

        return FinishesEarly::apply(response()->json([
            'success' => true, 'redemption' => $this->formatRedemption($redemption),
            'total_points' => $redemption->user->isDemo() ? 0 : (int) $redemption->user->total_points,
            'demo_total_points' => (int) $redemption->user->demo_total_points,
            'message' => __(RecordClass::simulatable($redemption) ? 'messages.cash_out_demo_received' : 'messages.cash_out_received'),
        ], 201));
    }

    public function history(Request $request, CashOutService $service): JsonResponse
    {
        return response()->json(['success' => true, 'redemptions' => $service->history($request->user())
            ->map(fn (RewardRedemption $r) => $this->formatRedemption($r))]);
    }

    public function accounts(Request $request, CashOutService $service): JsonResponse
    {
        return response()->json(['success' => true, 'accounts' => $service->payoutAccounts($request->user())
            ->map(function (UserPayoutAccount $account) {
                $destination = PayoutDestination::fromInput($account->destination_type, $account->bank_code ?? $account->provider, $account->account);

                return ['id' => $account->id, 'simulated' => RecordClass::ofPayoutAccount($account) === 'demo', 'destination_type' => $destination->type, 'provider' => $destination->provider,
                    'bank_code' => $destination->bankCode, 'masked' => $destination->masked(), 'last_used_at' => $account->last_used_at];
            })]);
    }

    public function saveAccount(Request $request, CashOutService $service): JsonResponse
    {
        try {
            $account = $service->savePayoutAccount($request->user(), $request->all());
        } catch (CashOutException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }
        return response()->json(['success' => true, 'account_id' => $account->id], 201);
    }

    public function deleteAccount(Request $request, int $id, CashOutService $service): JsonResponse
    {
        $service->deletePayoutAccount($request->user(), $id);

        return response()->json(['success' => true]);
    }

    private function formatRedemption(RewardRedemption $r): array
    {
        $type = $r->destination_type ?? 'ewallet';
        try {
            $masked = PayoutDestination::fromInput($type, $r->bank_code ?? $r->ewallet_provider, (string) $r->ewallet_account)->masked();
        } catch (InvalidArgumentException) {
            // Legacy cash accounts were free text: keep history readable without exposing them.
            $masked = '•••• ' . mb_substr((string) $r->ewallet_account, -4);
        }

        return [
            'id' => $r->id, 'simulated' => RecordClass::simulatable($r), 'status' => $r->payout_status, 'amount_sen' => $r->amount_sen,
            'points_spent' => (int) $r->points_spent,
            'destination' => ['type' => $type, 'provider' => $r->ewallet_provider, 'bank_code' => $r->bank_code, 'masked' => $masked],
            'payout_reference' => $r->payout_reference, 'reject_reason' => $r->reject_reason,
            'claimed_at' => $r->claimed_at, 'refunded_at' => $r->refunded_at,
            'paid_at' => $r->paid_at, 'due_at' => DueDate::for($r->created_at)->toIso8601String(),
            'created_at' => $r->created_at, 'provenance' => $r->provenance,
        ];
    }
}
