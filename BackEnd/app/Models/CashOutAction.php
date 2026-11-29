<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashOutAction extends Model
{
    public $timestamps = false;
    protected $fillable = ['redemption_id', 'action', 'action_id', 'payload_hash', 'claim_token', 'actor_id', 'result'];
    protected $casts = ['result' => 'array', 'created_at' => 'datetime'];
    public function redemption() { return $this->belongsTo(RewardRedemption::class, 'redemption_id'); }
}
