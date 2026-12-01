<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoPointsHistory extends Model
{
    protected $table = 'demo_points_history';

    protected $casts = [
        'user_id' => 'integer',
        'points_change' => 'integer',
        'balance_after' => 'integer',
        'source_id' => 'integer',
    ];
}

