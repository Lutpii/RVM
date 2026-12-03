<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BinAlertEpisode extends Model
{
    public function freshTimestamp() { return now()->utc(); }

    protected function asDateTime($value)
    {
        return is_string($value) ? \Illuminate\Support\Carbon::parse($value, 'UTC') : parent::asDateTime($value);
    }

    protected $guarded = ['id'];
    protected $casts = ['highest_band'=>'integer', 'opened_at'=>'datetime', 'last_notified_at'=>'datetime',
        'acknowledged_at'=>'datetime', 'closed_at'=>'datetime'];
}
