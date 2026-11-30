<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionItem extends Model
{
    public const CAPTURED = 'captured';
    public const CLASSIFIED = 'classified';
    public const REJECTED = 'rejected';
    public const DEPOSIT_PENDING = 'deposit_pending';
    public const DROPPED = 'dropped';
    public const NEEDS_CHECK = 'needs_check';
    public const CREDITED = 'credited';
    public const EXPIRED = 'expired';

    protected $fillable = [
        'session_id', 'machine_id', 'user_id', 'status', 'image_path', 'material',
        'confidence', 'is_mock', 'quoted_points', 'credited_points', 'simulated_points',
        'deposit_job_id', 'deposit_reserved_at', 'dropped_at', 'credited_at', 'reject_reason',
    ];

    protected $casts = [
        'is_mock' => 'boolean',
        'confidence' => 'decimal:4',
        'quoted_points' => 'integer',
        'credited_points' => 'integer',
        'simulated_points' => 'integer',
        'deposit_reserved_at' => 'datetime',
        'dropped_at' => 'datetime',
        'credited_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(RecyclingSession::class, 'session_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(RvmMachine::class, 'machine_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
