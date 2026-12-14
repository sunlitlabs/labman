<?php

use App\Mcp\LabManServer;
use Sunlit\Foundation\Foundation;

// The personal MCP address. The system address (/mcp/system, App\Mcp\SystemMcpServer) is registered by
// sunlitlabs/foundation. Sign-in is a LabMan API token (guard "labman-token", set in config/foundation.php)
// or a Claude custom connector (OAuth). What is switched on is set on Admin > AI access.
Foundation::mcp('/mcp', LabManServer::class);
