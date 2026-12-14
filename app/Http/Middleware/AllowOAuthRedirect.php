<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Mcp\McpOAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * LabMan's CSP says "form-action 'self'", and browsers apply that to the redirects that follow a form too.
 * Approving an OAuth connector ends with a redirect back to the app that asked (Claude), so the consent page,
 * and the sign-in page on the way to it, also allow that one origin.
 */
class AllowOAuthRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $origin = $this->origin($request);
        $csp = (string) config('foundation.headers.csp');

        if ($origin !== null && str_contains($csp, "form-action 'self'")) {
            $response->headers->set('Content-Security-Policy', str_replace("form-action 'self'", "form-action 'self' {$origin}", $csp));
        }

        return $response;
    }

    private function origin(Request $request): ?string
    {
        $url = match (true) {
            $request->routeIs('passport.authorizations.authorize') => $request->fullUrl(),
            $request->routeIs('login') && $request->hasSession() => (string) $request->session()->get('url.intended', ''),
            default => '',
        };

        if (! str_contains($url, '/oauth/authorize')) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $redirect = $query['redirect_uri'] ?? null;

        if (! is_string($redirect) || ! McpOAuth::allowsRedirect($redirect)) {
            return null;
        }

        $parts = parse_url($redirect);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        // Nothing that could add a second source or directive to the header.
        return preg_match('#^https?://[A-Za-z0-9.\-\[\]:]+$#', $origin) ? $origin : null;
    }
}
