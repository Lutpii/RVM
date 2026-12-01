<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoDataAnnotation extends Model
{
    public const UPDATED_AT = null;

    protected $casts = [
        'entity_id' => 'integer',
        'revision' => 'integer',
        'actor_id' => 'integer',
    ];
}

