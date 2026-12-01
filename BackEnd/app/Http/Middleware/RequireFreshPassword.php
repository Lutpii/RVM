<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class RequireFreshPassword
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = [
            'GET api/auth/me', 'POST api/auth/logout', 'POST api/auth/logout-all', 'PUT api/user/password',
        ];
        if ($request->user()?->must_change_password
            && !in_array($request->method().' '.$request->path(), $allowed, true)) {
            return response()->json(['success' => false, 'code' => 'password_change_required',
                'message' => __('messages.password_change_required')], 423);
        }
        return $next($request);
    }
}
