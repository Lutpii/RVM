<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoSourceKey extends Model
{
    public const UPDATED_AT = null;

    protected $casts = [
        'run_id' => 'integer',
        'entity_id' => 'integer',
    ];
}

