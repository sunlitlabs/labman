<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The MCP endpoint's feature switch (LABMAN_MCP_ENABLED): off means it does not exist (404). */
class McpEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('labman.mcp.enabled'), 404);

        return $next($request);
    }
}
