<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * LabMan's CSP allows no inline scripts. The package's time components inline theirs and take a nonce, so each
 * page gets one ($cspNonce in views) and the header allows exactly that. A route with a stricter policy of its own
 * (icons) is left alone. Must wrap SecurityHeaders, so the header is already there on the way out.
 */
class ScriptNonce
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);
        View::share('cspNonce', $nonce);
        // Package pages render their components without LabMan's views, and take the nonce from here.
        Vite::useCspNonce($nonce);

        $response = $next($request);

        $csp = (string) $response->headers->get('Content-Security-Policy');

        if (str_starts_with($csp, "default-src 'self'") && ! str_contains($csp, 'script-src')) {
            $response->headers->set('Content-Security-Policy', $csp."; script-src 'self' 'nonce-{$nonce}'");
        }

        return $response;
    }
}
