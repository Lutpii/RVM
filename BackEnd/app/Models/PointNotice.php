<?php

namespace App\Models;

use App\Support\PointNumbers;
use Illuminate\Database\Eloquent\Model;

class PointNotice extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['original_user_id'];
    protected $casts = ['seen_at' => 'datetime'];

    public function getPointsAttribute($value): int|string { return PointNumbers::json($value); }
    public function getBalanceAfterAttribute($value): int|string { return PointNumbers::json($value); }
}
