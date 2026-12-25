<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Server-rendered pages for visitors and crawlers read the catalogue without a cookie. Do not create a session for each of those. */
class StatelessWithoutCookie
{
    public function handle(Request $r, Closure $next)
    {
        if ($r->isMethod('GET') && $r->hasHeader('X-Server-Render') && ! $r->cookies->has(config('session.cookie'))) {
            config(['session.driver' => 'array']);
        }

        $res = $next($r);
        // A slow read that began before sign-in must not hand the browser its old session back. /me still renews the cookie.
        if ($r->isMethod('GET') && $r->cookies->has(config('session.cookie')) && ! $r->is('api/v1/me')) {
            $res->headers->removeCookie(config('session.cookie'), config('session.path'), config('session.domain'));
        }

        return $res;
    }
}
