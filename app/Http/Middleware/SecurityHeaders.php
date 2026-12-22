<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to every response.
 *
 * The Content Security Policy only allows scripts and styles served by this
 * app itself, which blocks injected <script> tags (XSS). AngularJS runs in
 * "ng-csp" mode so that it works without 'unsafe-eval'.
 */
class SecurityHeaders
{
    private const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        ."connect-src 'self'; font-src 'self'; object-src 'none'; frame-ancestors 'none'; "
        ."base-uri 'self'; form-action 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Laravel's debug error page uses inline styles, so leave it readable in local development.
        $isDebugErrorPage = config('app.debug') && $response->getStatusCode() >= 500;

        if (! $isDebugErrorPage) {
            $response->headers->set('Content-Security-Policy', self::CSP);
        }

        return $response;
    }
}
