<?php

use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StatelessWithoutCookie;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The website and API share one origin, so the API uses secure session cookies with CSRF protection rather than tokens in the browser.
        then: function () {
            Route::middleware(['web', 'throttle:api'])->prefix('api/v1')->group(base_path('routes/api.php'));
            Route::middleware(['web', 'throttle:api', 'staff'])->prefix('api/v1/admin')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $m): void {
        $m->trustProxies(at: explode(',', env('TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')));
        $m->web(prepend: [StatelessWithoutCookie::class], append: [EnsureActive::class, SetLocale::class]);
        $m->validateCsrfTokens(except: ['api/v1/payments/razorpay/webhook']);
        $m->alias(['can.do' => RequirePermission::class, 'staff' => \App\Http\Middleware\RequireStaff::class]);
        $m->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $e): void {
        $e->shouldRenderJsonWhen(fn (Request $r) => true);
        $e->dontFlash(['password', 'code', 'razorpay_signature']);
    })->create();
