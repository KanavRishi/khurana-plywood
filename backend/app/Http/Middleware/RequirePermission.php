<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePermission
{
    public function handle(Request $r, Closure $next, string ...$any)
    {
        abort_unless(array_intersect($any, $r->user()?->permissionSlugs() ?? []), 403, 'Your role does not allow this.');

        return $next($r);
    }
}
