<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RewardRedemption;
use App\Support\FinishesEarly;
use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Support\RecordClass;
use App\Support\ReportingScope;
use App\Services\CashOut\CashOutException;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\DueDate;
use App\Services\CashOut\PayoutDestination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CashOutAdminController extends Controller
{
    public function index(Request $request, CashOutService $service): JsonResponse
    {
        $input = $request->validate(['status' => 'sometimes|in:awaiting,in_transfer,needs_check,paid,rejected,failed',
            'per_page' => 'sometimes|integer|between:1,100', 'scope' => 'sometimes|in:real,demo']);
        $scope = $input['scope'] ?? 'real';
        $rows = $service->adminQueue($input['status'] ?? 'awaiting', (int) ($input['per_page'] ?? 20), $scope);
        $earnings = $this->earnedPointsFor($rows->getCollection()->pluck('user_id')->all());
        $rows->getCollection()->transform(fn ($r) => $this->formatRow($r, (int) ($earnings[$r->user_id] ?? 0)));

        return response()->json(['success' => true, 'cash_outs' => $rows, 'summary' => $service->adminSummary($scope)]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $r = RewardRedemption::cashOut()->with(['user:id,name', 'claimedBy:id,name', 'notifications'])->findOrFail($id);
        $earnings = $this->earnedPointsFor([$r->user_id]);
        $data = $this->formatRow($r, (int) ($earnings[$r->user_id] ?? 0));
        $actionable = ($r->payout_method === 'manual' && RecordClass::payable($r))
            || ($r->payout_method === 'simulated' && RecordClass::simulatable($r));
        if ($actionable && $r->payout_status === 'processing' && (int) $r->claimed_by === $request->user()->id) {
            $data['claim_token'] = $r->claim_token;
        }

        return response()->json(['success' => true, 'cash_out' => $data]);
    }

    public function claim(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'claim'); }
    public function release(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'release'); }
    public function needsCheck(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'needs_check'); }
    public function paid(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'paid'); }
    public function reject(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'reject'); }
    public function resolve(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'resolve'); }

    public function resendNotification(Request $request, int $id, CashOutService $service): JsonResponse { return $this->perform($request, $id, $service, 'resend'); }

    private function perform(Request $request, int $id, CashOutService $service, string $action): JsonResponse
    {
        $input = $request->validate(['action_id' => 'required|string', 'claim_token' => 'sometimes|nullable|string',
            'reference' => 'sometimes|nullable|string', 'note' => 'sometimes|nullable|string',
            'reason_code' => 'sometimes|nullable|string', 'reason_text' => 'sometimes|nullable|string', 'resolution' => 'sometimes|nullable|string']);
        $r = RewardRedemption::cashOut()->findOrFail($id);
        $admin = $request->user();
        $actionId = $input['action_id'];
        $token = $input['claim_token'] ?? '';
        try {
            $result = match ($action) {
                'resend' => $service->resendNotifications($r, $admin, $actionId),
                'claim' => $service->claim($r, $admin, $actionId),
                'release' => $service->release($r, $admin, $actionId, $token),
                'needs_check' => $service->markNeedsCheck($r, $admin, $actionId, $token, $input['note'] ?? null),
                'paid' => $service->markPaid($r, $admin, $actionId, $token, $input['reference'] ?? ''),
                'reject' => $service->reject($r, $admin, $actionId, $input['reason_code'] ?? '', $input['reason_text'] ?? null),
                'resolve' => $service->resolve($r, $admin, $actionId, $token, $input['resolution'] ?? '', $input['reference'] ?? null),
            };
        } catch (CashOutException $e) {
            return response()->json(array_merge(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->payload), $e->httpStatus);
        }

        return FinishesEarly::apply(response()->json(array_merge(['success' => true], $result)));
    }

    private function earnedPointsFor(array $userIds): array
    {
        $end = now('Asia/Kuala_Lumpur');

        // One aggregate for the page. Legacy admin edits are stored as earned,
        // identified by the description written by AdminController::updateUser.
        return PointsHistory::whereIn('user_id', $userIds)->where('type', 'earned')
            ->whereNull('source')
            ->where(fn ($q) => $q->whereNull('transaction_id')->orWhereHas('transaction',
                fn ($tx) => ReportingScope::applyClass($tx, 'transactions', 'real')))
            ->where(fn ($q) => $q->whereNull('session_id')->orWhereIn('session_id',
                ReportingScope::applyClass(RecyclingSession::query(), 'recycling_sessions', 'real')->select('id')))
            ->whereBetween('created_at', [$end->copy()->subDays(7), $end])
            ->where(fn ($q) => $q->whereNull('description')->orWhere('description', 'not like', 'Admin adjustment by %'))
            ->selectRaw('user_id, SUM(points_change) AS total')->groupBy('user_id')
            ->pluck('total', 'user_id')->all();
    }

    private function formatRow(RewardRedemption $r, int $earnedPoints): array
    {
        $simulated = RecordClass::simulatable($r);
        $payable = $r->payout_method === 'manual' && RecordClass::payable($r);
        $type = $r->destination_type ?? 'ewallet';
        try {
            $howToPay = $payable ? PayoutDestination::fromInput($type, $r->bank_code ?? $r->ewallet_provider, (string) $r->ewallet_account)->howToPay() : null;
        } catch (InvalidArgumentException) {
            $howToPay = null;
        }
        $due = DueDate::for($r->created_at);
        $notifications = [];
        foreach (['telegram', 'email'] as $channel) {
            $states = $payable ? $r->notifications->whereNull('suppressed_at')->where('channel', $channel)->pluck('status') : collect();
            $notifications[$channel] = $states->isEmpty() ? null : ($states->contains('failed') ? 'failed' : ($states->contains('pending') ? 'pending' : 'sent'));
        }

        return [
            'id' => $r->id, 'simulated' => $simulated,
            'notice' => $simulated ? __('messages.cash_out_demo_notice') : ($payable ? null : __('messages.cash_out_not_payable')),
            'user' => ['id' => $r->user_id, 'name' => $r->user?->name ?? $r->user_name_snapshot],
            'earned_points_7d' => $earnedPoints,
            'high_earning' => $earnedPoints >= (int) config('rvm.high_earning_points_7d', 1000),
            'destination' => ['type' => $type, 'provider' => $r->ewallet_provider, 'bank_code' => $r->bank_code,
                'account' => $payable ? $r->ewallet_account : null, 'how_to_pay' => $howToPay],
            'amount_sen' => $r->amount_sen, 'points_spent' => (int) $r->points_spent, 'status' => $r->payout_status,
            'payout_method' => $r->payout_method, 'email_enabled' => $payable && config('mail.default') !== 'log',
            'claimed_by' => $r->claimedBy ? ['id' => $r->claimedBy->id, 'name' => $r->claimedBy->name] : null,
            'needs_reconciliation' => $r->needs_reconciliation, 'reconciliation_note' => $r->reconciliation_note,
            'payout_reference' => $r->payout_reference, 'reject_reason' => $r->reject_reason, 'paid_at' => $r->paid_at,
            'due_at' => $due->toIso8601String(), 'overdue' => now('Asia/Kuala_Lumpur')->gt($due),
            'created_at' => $r->created_at, 'provenance' => $r->provenance, 'notifications' => $notifications,
        ];
    }
}
