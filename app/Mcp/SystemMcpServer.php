<?php

namespace App\Mcp;

use Sunlit\Foundation\Mcp\SystemServer;
use Sunlit\Foundation\Mcp\Tools\ApprovePerson;
use Sunlit\Foundation\Mcp\Tools\ListPeople;

/**
 * The system address (POST /mcp/system), admins only: the package's site tools (health, sign-up, invitations)
 * plus every LabMan tool. Named in config/foundation.php.
 */
class SystemMcpServer extends SystemServer
{
    public int $defaultPaginationLength = 200;

    public int $maxPaginationLength = 200;

    protected function boot(): void
    {
        parent::boot();

        $this->name = 'LabMan (system)';
        $this->version = '0.4.0';
        $this->instructions = 'LabMan is a home-lab dashboard, and this connection manages it. Use list_services/list_servers/get_status to see what exists and what is healthy. '
            .'Ask before deleting anything, replacing via import, changing settings that affect who can see data, or pushing to Nginx Proxy Manager. '
            .'For Nginx Proxy Manager always run the preview tool first, show the user the diff, and only apply what they approve. '
            .'Scripts and machine users act on real machines over SSH: show the user the script, the machines, the values and the mode (or the preview output) and set confirm only after they approved exactly that. '
            .'Connection passwords and tokens the user gives you go straight into the matching tool: never repeat or store them elsewhere.';

        $this->tools = [
            // LabMan's list_users and approve_user know its roles and account states, which the package's do not.
            ...array_values(array_diff($this->tools, [ListPeople::class, ApprovePerson::class])),
            ...array_map(fn (Tool $t) => new ToolAdapter($t), LabManServer::registry()),
        ];
    }
}
