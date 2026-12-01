<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoGenerationRun extends Model
{
    public const UPDATED_AT = null;

    protected $casts = [
        'seed' => 'integer',
        'window_start' => 'datetime',
        'window_end' => 'datetime',
    ];
}

