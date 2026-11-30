<?php

use App\Http\Middleware\McpEnabled;
use App\Http\Middleware\NodeModeOnly;
use App\Mcp\LabManServer;
use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Foundation;

// The MCP endpoint. Sign-in is the foundation's: a LabMan API token (guard "labman-token", set in
// config/foundation.php) or, with MCP_OAUTH=true, a Claude custom connector. The feature switch is
// checked here, the Origin check is the package's (config/mcp.php), and a node (LABMAN_MODE=node) answers 404.
Foundation::mcp('/mcp', LabManServer::class)->middleware([NodeModeOnly::class, McpEnabled::class]);

// The package also registers GET and DELETE on the same path (answered 405): hide those in node mode too.
foreach (Route::getRoutes()->getRoutes() as $route) {
    if ($route->uri() === 'mcp' && ! in_array(NodeModeOnly::class, $route->middleware(), true)) {
        $route->middleware(NodeModeOnly::class);
    }
}
