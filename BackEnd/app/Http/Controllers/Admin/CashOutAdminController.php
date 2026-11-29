<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RewardRedemption;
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
        $input = $request->validate(['status' => 'sometimes|in:awaiting,in_transfer,needs_check,paid,rejected,failed', 'per_page' => 'sometimes|integer|between:1,100']);
        $rows = $service->adminQueue($input['status'] ?? 'awaiting', (int) ($input['per_page'] ?? 20));
        $rows->getCollection()->transform(fn ($r) => $this->formatRow($r, $request));

        return response()->json(['success' => true, 'cash_outs' => $rows, 'summary' => $service->adminSummary()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $r = RewardRedemption::cashOut()->with(['user:id,name', 'claimedBy:id,name', 'notifications'])->findOrFail($id);
        $data = $this->formatRow($r, $request);
        if ($r->payout_method === 'manual' && $r->payout_status === 'processing' && (int) $r->claimed_by === $request->user()->id) {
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

        return response()->json(array_merge(['success' => true], $result));
    }

    private function formatRow(RewardRedemption $r, Request $request): array
    {
        $type = $r->destination_type ?? 'ewallet';
        try {
            $howToPay = PayoutDestination::fromInput($type, $r->bank_code ?? $r->ewallet_provider, (string) $r->ewallet_account)->howToPay();
        } catch (InvalidArgumentException) {
            $howToPay = null;
        }
        $due = DueDate::for($r->created_at);
        $notifications = [];
        foreach (['telegram', 'email'] as $channel) {
            $states = $r->notifications->where('channel', $channel)->pluck('status');
            $notifications[$channel] = $states->isEmpty() ? null : ($states->contains('failed') ? 'failed' : ($states->contains('pending') ? 'pending' : 'sent'));
        }

        return [
            'id' => $r->id, 'user' => ['id' => $r->user_id, 'name' => $r->user?->name ?? $r->user_name_snapshot],
            'destination' => ['type' => $type, 'provider' => $r->ewallet_provider, 'bank_code' => $r->bank_code,
                'account' => $r->ewallet_account, 'how_to_pay' => $howToPay],
            'amount_sen' => $r->amount_sen, 'points_spent' => (int) $r->points_spent, 'status' => $r->payout_status,
            'payout_method' => $r->payout_method, 'email_enabled' => config('mail.default') !== 'log',
            'claimed_by' => $r->claimedBy ? ['id' => $r->claimedBy->id, 'name' => $r->claimedBy->name] : null,
            'needs_reconciliation' => $r->needs_reconciliation, 'reconciliation_note' => $r->reconciliation_note,
            'payout_reference' => $r->payout_reference, 'reject_reason' => $r->reject_reason, 'paid_at' => $r->paid_at,
            'due_at' => $due->toIso8601String(), 'overdue' => now('Asia/Kuala_Lumpur')->gt($due),
            'created_at' => $r->created_at, 'provenance' => $r->provenance, 'notifications' => $notifications,
        ];
    }
}
