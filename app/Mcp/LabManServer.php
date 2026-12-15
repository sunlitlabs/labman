<?php

namespace App\Mcp;

use App\Mcp\Tools\AccessTools;
use App\Mcp\Tools\AdguardTools;
use App\Mcp\Tools\CatalogTools;
use App\Mcp\Tools\DeployTools;
use App\Mcp\Tools\LinkTools;
use App\Mcp\Tools\NodeTools;
use App\Mcp\Tools\NpmTools;
use App\Mcp\Tools\ScriptTools;
use App\Mcp\Tools\VaultTools;
use App\Mcp\Tools\ZoneTools;
use Laravel\Mcp\Server;

/**
 * LabMan's personal MCP server (POST /mcp, registered in routes/ai.php): the dashboard as the signed-in
 * person, reading only. Everything that manages the lab is on the system address (SystemMcpServer).
 */
class LabManServer extends Server
{
    protected string $name = 'LabMan';

    protected string $version = '0.4.0';

    protected string $instructions = 'LabMan is a home-lab dashboard. Use list_services, list_servers, list_links and get_status to see what exists and what is healthy. '
        .'This connection only reads, and shows what the person can see in LabMan.';

    // Send the whole tool list in one page: many clients never ask for the next one.
    public int $defaultPaginationLength = 200;

    public int $maxPaginationLength = 200;

    protected function boot(): void
    {
        $this->tools = array_values(array_map(
            fn (Tool $t) => new ToolAdapter($t, personal: true),
            array_filter(self::registry(), fn (Tool $t) => $t->isPersonal()),
        ));
    }

    /** Every LabMan tool, for both servers. @return list<Tool> */
    public static function registry(): array
    {
        return array_merge(
            CatalogTools::all(),
            NpmTools::all(),
            ZoneTools::all(),
            AdguardTools::all(),
            LinkTools::all(),
            NodeTools::all(),
            ScriptTools::all(),
            DeployTools::all(),
            AccessTools::all(),
            VaultTools::all(),
        );
    }
}
