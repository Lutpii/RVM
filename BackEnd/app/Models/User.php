<?php
// app/Models/User.php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\Builder;

class User extends Authenticatable {
    use HasApiTokens, Notifiable;
    protected $fillable = ['name','email','phone','password_hash','google_id','avatar_url','avatar_icon','total_points','role','is_verified','otp_code','otp_expires_at','preferred_language','theme_preference','account_status'];
    protected $hidden   = ['password_hash','otp_code'];
    protected $casts    = ['display_no' => 'integer', 'last_login_at' => 'datetime',
        'account_role' => 'string', 'must_change_password' => 'boolean'];

    public function getDemoTotalPointsAttribute($value): int|string
    {
        return \App\Support\PointNumbers::json($value);
    }

    public function effectiveRole(): string
    {
        $role = $this->account_role ?? $this->role;
        return in_array($role, ['user', 'admin', 'demo'], true) ? $role : 'unknown';
    }

    public function isDemo(): bool { return $this->effectiveRole() === 'demo'; }
    public function isAdminRole(): bool { return $this->effectiveRole() === 'admin'; }
    public function canEarnOrSpend(): bool { return $this->effectiveRole() !== 'unknown'; }

    public function scopeEffectiveRole(Builder $query, string $role): Builder
    {
        // BINARY keeps SQL consistent with PHP even under a case-insensitive DB collation.
        $column = 'CAST(COALESCE(users.account_role, users.role, \'\') AS BINARY)';
        if ($role === 'unknown') return $query->whereRaw("$column NOT IN (?, ?, ?)", ['user', 'admin', 'demo']);
        if (!in_array($role, ['user', 'admin', 'demo'], true)) return $query->whereRaw('1 = 0');
        return $query->whereRaw("$column = ?", [$role]);
    }

    protected static function booted(): void
    {
        static::created(fn (User $user) => $user->assignDisplayNo());
    }

    // Admin-facing number in registration order (USR-0042), see the
    // 2026_11_15 migration. Two sign-ups at the same moment can read the same
    // max(display_no); the unique index rejects the second, which retries.
    public function assignDisplayNo(): void
    {
        if ($this->display_no !== null) return;

        for ($attempt = 0; ; $attempt++) {
            $candidate = static::displayNoCandidate($attempt);
            try {
                static::query()->whereKey($this->getKey())->whereNull('display_no')
                    ->update(['display_no' => $candidate]);
                $this->display_no = $candidate;
                $this->syncOriginalAttribute('display_no');
                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 4) throw $e;
            }
        }
    }

    // A retry reads with FOR UPDATE: inside a long transaction (e.g. the demo
    // data generator) a plain read keeps seeing its old snapshot and would
    // collide again; a locking read sees the latest committed number.
    protected static function displayNoCandidate(int $attempt): int
    {
        $query = static::query();
        if ($attempt > 0) $query->lockForUpdate();
        return (int) $query->max('display_no') + 1;
    }
    public function recyclingSessions() { return $this->hasMany(RecyclingSession::class); }
    public function transactions()      { return $this->hasMany(Transaction::class); }
    public function pointsHistory()     { return $this->hasMany(PointsHistory::class); }

    // recycling_sessions.user_id / transactions.user_id are NOT NULL foreign
    // keys, so a "Continue as Guest" kiosk session (no login, no real
    // account) is attributed to this single shared placeholder account
    // instead of requiring a schema change to make those columns nullable.
    // Its total_points/is_verified/etc. are never actually used by anything
    // (no one logs into it), it just exists so guest activity has a real,
    // queryable row in recycling_sessions/transactions and therefore counts
    // in the admin dashboard's existing Transaction-based stats without
    // those queries needing to change at all.
    const GUEST_EMAIL = 'guest@rvm.system';

    public static function guest(): self
    {
        return static::firstOrCreate(
            ['email' => self::GUEST_EMAIL],
            // total_points explicit (not just relying on the column's DB
            // default) - firstOrCreate's insert path doesn't re-fetch DB-side
            // defaults into the in-memory model, so without this the very
            // first call in a fresh install returns an instance with
            // total_points still null, which then fails recycling_sessions'
            // NOT NULL start_points/end_points on the first guest session.
            ['name' => 'Guest', 'role' => 'user', 'is_verified' => 1, 'total_points' => 0]
        );
    }
}
