<?php

namespace App\Support;

use App\Models\RewardRedemption;
use App\Services\CashOut\DueDate;
use App\Services\CashOut\PayoutDestination;
use InvalidArgumentException;

/** Shared owner-visible cash-out allowlist. Never serialize the underlying model. */
final class CashOutPresenter
{
    public static function format(RewardRedemption $r): array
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
