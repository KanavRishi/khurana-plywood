<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Blocking an account takes effect on its next request, not at its next sign-in. */
class EnsureActive
{
    public function handle(Request $r, Closure $next)
    {
        if (Auth::user() && Auth::user()->status !== 'active') {
            Auth::logout();
            $r->session()->invalidate();

            return response()->json(['message' => 'This account has been blocked. Please contact the store.', 'code' => 'blocked'], 403);
        }

        return $next($r);
    }
}
