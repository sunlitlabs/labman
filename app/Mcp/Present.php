<?php

namespace App\Mcp;

use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Monitoring\StatusView;

/** Shapes models into the plain arrays MCP tools return. Never includes secrets. */
final class Present
{
    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    public static function link(\App\Models\Link $link): array
    {
        return [
            'id' => $link->id, 'name' => $link->name, 'url' => $link->url, 'group' => $link->group, 'notes' => $link->notes,
            'icon' => $link->icon, 'on_dashboard' => (bool) $link->on_dashboard,
        ];
    }

    public static function server(Server $server): array
    {
        $status = StatusView::of($server);

        return self::forViewer([
            'id' => $server->id,
            'name' => $server->name,
            'address' => $server->address,
            'domain' => $server->domain,
            'extra_domains' => self::extras($server),
            'alternates' => \App\Support\Alternates::of($server),
            'group' => $server->group,
            'ports' => $server->ports ?? [],
            'ssh_user' => $server->ssh_user,
            'run_user' => $server->run_user,
            'ssh_port' => (int) $server->ssh_port,
            'ssh_command' => $server->sshCommand(),
            'notes' => $server->notes,
            'monitor' => (bool) $server->monitor,
            'on_dashboard' => (bool) $server->on_dashboard,
            'check_ssh' => (bool) $server->check_ssh,
            'icon' => $server->icon,
            'state' => $status['state'],
            'stale' => $status['stale'],
            'checked_at' => $status['checked_at'],
            'checks' => $status['checks'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function service(Service $service): array
    {
        $status = StatusView::of($service);

        return self::forViewer([
            'id' => $service->id,
            'name' => $service->name,
            'domain' => $service->domain,
            'public_domain' => $service->public_domain,
            'extra_domains' => self::extras($service),
            'alternates' => \App\Support\Alternates::of($service),
            'family' => $service->family,
            'server' => $service->server?->name,
            'server_id' => $service->server_id,
            'address' => $service->address,
            'port' => $service->port,
            'scheme' => $service->scheme,
            'path' => $service->path,
            'group' => $service->group,
            'expect' => $service->expect,
            'verify_tls' => $service->verify_tls,
            'public_check' => $service->public_check,
            'websockets' => $service->websockets,
            'notes' => $service->notes,
            'health_path' => $service->health_path,
            'update_script' => $service->update_script,
            'update_params' => $service->update_params ?: new \stdClass,
            'monitor' => (bool) $service->monitor,
            'on_dashboard' => (bool) $service->on_dashboard,
            'check_tcp' => (bool) $service->check_tcp,
            'icon' => $service->icon,
            'open_url' => $service->openUrl(),
            'backend_url' => $service->backendUrl(),
            'npm_host_id' => $service->npm_host_id,
            'state' => $status['state'],
            'stale' => $status['stale'],
            'checked_at' => $status['checked_at'],
            'checks' => $status['checks'],
        ]);
    }

    /** What the admin screens alone show (run accounts, update scripts and their values, NPM ids). */
    private const ADMIN_ONLY = ['run_user', 'update_script', 'update_params', 'npm_host_id'];

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function forViewer(array $row): array
    {
        // Set by the MCP and web guards; with no caller (a command) nothing is hidden.
        $user = auth()->user();

        return $user === null || $user->isAdmin() ? $row : array_diff_key($row, array_flip(self::ADMIN_ONLY));
    }

    /** @return list<string> every extra name, local ones first */
    private static function extras($item): array
    {
        $extra = \App\Support\Domains::extras($item->extra_domains);

        return array_merge($extra['local'], $extra['public']);
    }

    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'status' => $user->status,
        ];
    }
}
