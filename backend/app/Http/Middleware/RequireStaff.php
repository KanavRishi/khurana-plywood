<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireStaff
{
    public function handle(Request $r, Closure $next)
    {
        abort_unless($r->user(), 401, 'Please sign in.');
        abort_unless($r->user()->is_staff, 403, 'This area is for store staff.');

        $res = $next($r);
        $res->headers->set('Cache-Control', 'no-store'); // also works for file downloads

        return $res;
    }
}
