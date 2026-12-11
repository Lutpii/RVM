<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointAdjustmentOperation extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['payload_hash', 'internal_note', 'response_json'];
    protected $casts = ['response_json' => 'array'];
}
