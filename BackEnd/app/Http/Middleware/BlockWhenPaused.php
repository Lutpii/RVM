<?php

namespace App\Http\Middleware;

use App\Exceptions\PausedForMaintenance;
use App\Support\OpsPause;
use Closure;
use Illuminate\Http\Request;

class BlockWhenPaused
{
    public function handle(Request $request, Closure $next, ?string $mode = null)
    {
        // Profile/status-only edits remain open. Later role/wallet writers must
        // take the barrier themselves even if their route uses this fast hint.
        $admission = $mode !== 'account-edit'
            || $request->hasAny(['total_points', 'role', 'account_role', 'demo_total_points']);
        if ($admission && OpsPause::active()) throw new PausedForMaintenance();
        return $next($request);
    }
}
