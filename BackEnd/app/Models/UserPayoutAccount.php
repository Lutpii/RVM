<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserPayoutAccount extends Model
{
    protected $fillable = ['user_id', 'destination_type', 'provider', 'bank_code', 'account', 'last_used_at'];
    protected $casts = ['last_used_at' => 'datetime', 'is_demo' => 'boolean'];
    public function user() { return $this->belongsTo(User::class); }
}
