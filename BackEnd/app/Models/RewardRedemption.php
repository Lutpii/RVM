<?php
// BackEnd/app/Models/RewardRedemption.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RewardRedemption extends Model
{
    protected $fillable = [
        'user_id', 'reward_item_id', 'reward_name', 'points_spent',
        'cash_amount_rm', 'ewallet_provider', 'ewallet_account',
        'voucher_code', 'used_at', 'used_by',
        'payout_status', 'payout_method', 'destination_type', 'bank_code', 'amount_sen', 'rate_snapshot',
        'claimed_by', 'claimed_at', 'claim_token', 'payout_reference', 'paid_at', 'paid_by', 'reject_reason',
        'refunded_at', 'refund_points_history_id', 'operation_id', 'create_payload_hash',
        'needs_reconciliation', 'reconciliation_note', 'user_name_snapshot', 'user_email_snapshot',
        'telegram_message_id', 'provenance', 'source_payout_account_id',
    ];

    protected $casts = ['cash_amount_rm' => 'float', 'used_at' => 'datetime', 'amount_sen' => 'integer',
        'rate_snapshot' => 'array', 'claimed_at' => 'datetime', 'paid_at' => 'datetime',
        'refunded_at' => 'datetime', 'needs_reconciliation' => 'boolean', 'source_payout_account_id' => 'integer',
        'is_demo' => 'boolean', 'demo_refund_history_id' => 'integer',
        // Voucher deadline in UTC (legacy created_at/used_at stay in MYT).
        'expires_at' => \App\Casts\UtcDateTime::class];

    public function scopeCashOut($query) { return $query->whereNotNull('ewallet_provider'); }
    public function isCashOut(): bool { return $this->ewallet_provider !== null; }

    public function user()      { return $this->belongsTo(User::class); }
    public function rewardItem(){ return $this->belongsTo(RewardItem::class); }
    public function claimedBy() { return $this->belongsTo(User::class, 'claimed_by'); }
    public function notifications() { return $this->hasMany(CashOutNotification::class, 'redemption_id'); }

    // The reward name was saved in Malay when the voucher was redeemed; the
    // English / Indonesian versions come from the reward card (null when the
    // card is gone or has no translation, and the page then shows Malay).
    public function rewardNameTranslations(): array
    {
        return [
            'reward_name_en' => $this->rewardItem?->name_en,
            'reward_name_id' => $this->rewardItem?->name_id,
        ];
    }
}
