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
use App\Mcp\Tools\ZoneTools;
use Laravel\Mcp\Server;

/** LabMan's MCP server (POST /mcp, registered in routes/ai.php). */
class LabManServer extends Server
{
    protected string $name = 'LabMan';

    protected string $version = '0.3.0';

    protected string $instructions = 'LabMan is a home-lab dashboard. Use list_services/list_servers/get_status to see what exists and what is healthy. '
        .'Admin tools change the configuration; ask before deleting anything, replacing via import, changing settings that affect who can see data, or pushing to Nginx Proxy Manager. '
        .'For Nginx Proxy Manager always run the preview tool first, show the user the diff, and only apply what they approve. '
        .'Scripts and machine users act on real machines over SSH: show the user the script, the machines, the values and the mode (or the preview output) and set confirm only after they approved exactly that. '
        .'Connection passwords and tokens the user gives you go straight into the matching tool: never repeat or store them elsewhere.';

    // Send the whole tool list in one page: many clients never ask for the next one.
    public int $defaultPaginationLength = 200;

    public int $maxPaginationLength = 200;

    protected function boot(): void
    {
        $this->tools = array_map(fn (Tool $t) => new ToolAdapter($t), self::registry());
    }

    /** @return list<Tool> */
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
        );
    }
}
