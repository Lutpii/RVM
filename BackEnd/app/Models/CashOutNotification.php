<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashOutNotification extends Model
{
    protected $fillable = ['redemption_id', 'channel', 'step', 'event', 'status', 'attempts', 'last_error', 'sent_at'];
    protected $casts = ['attempts' => 'integer', 'sent_at' => 'datetime'];
    public function redemption() { return $this->belongsTo(RewardRedemption::class, 'redemption_id'); }
}
