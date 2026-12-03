<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BinAlertNotification extends Model
{
    public function freshTimestamp() { return now()->utc(); }

    protected function asDateTime($value)
    {
        return is_string($value) ? \Illuminate\Support\Carbon::parse($value, 'UTC') : parent::asDateTime($value);
    }

    protected $guarded = ['id'];
    protected $casts = ['band'=>'integer', 'slot'=>'integer', 'attempts'=>'integer', 'next_attempt_at'=>'datetime',
        'lease_until'=>'datetime', 'sent_at'=>'datetime'];
}
