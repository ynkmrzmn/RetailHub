<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Security headers (CSP, clickjacking and MIME-sniffing protection) on every response.
        $middleware->append(SecurityHeaders::class);

        // On Vercel, HTTPS ends at Vercel's proxy. Trusting it makes Laravel see the real
        // scheme (so asset() URLs are https) and the real client IP (for login throttling).
        // Vercel overwrites X-Forwarded-For itself, so clients cannot spoof it there.
        if (env('VERCEL')) {
            $middleware->trustProxies(at: '*');
        }

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The AngularJS client always expects JSON from /api, including for errors.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
