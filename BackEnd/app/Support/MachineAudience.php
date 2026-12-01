<?php

namespace App\Support;

use App\Models\{RecyclingSession, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class MachineAudience
{
    public static function for(?User $viewer): string
    {
        return match ($viewer?->effectiveRole()) {
            'admin' => 'all', 'demo' => 'demo', default => 'real',
        };
    }

    // Public discovery does not run auth:sanctum. Presented credentials must
    // be checked even if a guard already has an anonymous/cached user.
    public static function viewer(Request $request): ?User
    {
        if (!$request->hasHeader('Authorization')) return $request->user('sanctum');
        $token = $request->bearerToken();
        $access = $token ? PersonalAccessToken::findToken($token) : null;
        $expiration = config('sanctum.expiration');
        abort_unless($access && (!$access->expires_at || $access->expires_at->isFuture())
            && (!$expiration || $access->created_at->gt(now()->subMinutes($expiration)))
            && $access->tokenable instanceof User && $access->tokenable->account_status !== 'suspended', 401);
        return $access->tokenable;
    }

    public static function machines(Builder $query, ?User $viewer): Builder
    {
        return match (self::for($viewer)) {
            'all' => $query, 'demo' => $query->where('is_demo', true),
            default => $query->where('is_demo', false),
        };
    }

    public static function realPhone(Request $request): bool
    {
        return !$request->attributes->get('via_kiosk_token') && self::for($request->user()) === 'real';
    }

    public static function sessions(Builder $query, Request $request): Builder
    {
        return self::realPhone($request) ? ReportingScope::applyClass($query, 'recycling_sessions', 'real') : $query;
    }

    public static function visible(RecyclingSession $session, Request $request): bool
    {
        return !self::realPhone($request) || RecordClass::ofSession($session) === 'real';
    }

    public static function conflict(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'session_already_active',
            'message' => __('messages.session_already_active')], 409);
    }
}
