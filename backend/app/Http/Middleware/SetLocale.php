<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $r, Closure $next)
    {
        $l = $r->header('X-Locale', 'en');
        app()->setLocale(in_array($l, config('shop.locales'), true) ? $l : 'en');

        return $next($r);
    }
}
