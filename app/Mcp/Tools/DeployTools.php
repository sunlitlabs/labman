<?php

namespace App\Mcp\Tools;

use App\Coolify\Connection;
use App\Coolify\CoolifyClient;
use App\Coolify\CoolifyException;
use App\Coolify\Deployer;
use App\Coolify\Discovery;
use App\Mcp\McpContext;
use App\Mcp\Tool;
use App\Mcp\ToolException;
use App\Models\Service;
use App\Models\TrackedApp;
use Closure;

/** Coolify deployments and discovery over MCP. The connection tokens are entered in the web interface only. */
final class DeployTools
{
    /** @return list<Tool> */
    public static function all(): array
    {
        $app = ['app' => Tool::str('The tracked app: its name or Coolify application id.')];
        $resource = ['uuid' => Tool::str('The Coolify resource id, from coolify_resources.')];

        return [
            new Tool('coolify_status', 'Coolify connection status', 'Whether Coolify is connected and reachable, and whether a GitHub token is saved. Never returns a token.',
                [], [], 'admin', true, false, function () {
                    $out = ['connected' => Connection::exists(), 'url' => Connection::url(), 'github_token_saved' => Connection::githubToken() !== null, 'version' => null, 'problem' => null];
                    if ($out['connected']) {
                        try {
                            $out['version'] = app(CoolifyClient::class)->version();
                        } catch (CoolifyException $e) {
                            $out['problem'] = $e->getMessage();
                        }
                    }

                    return $out;
                }),

            new Tool('coolify_resources', 'List what Coolify is running', 'Applications, services and databases with server, status, ports and domains, and whether each is linked to a LabMan service, unlinked or ignored.',
                [], [], 'admin', true, false, fn () => self::guard(fn () => ['resources' => array_map(fn (array $r) => ['service' => $r['service']?->name, 'suggestion' => $r['suggestion']?->name] + $r, Discovery::resources())])),

            new Tool('coolify_link', 'Link or ignore a Coolify resource', 'Link a resource to an existing LabMan service (service), or set ignore true. ignore false with no service removes the link. The service is not changed.',
                $resource + ['service' => Tool::str('Name of the LabMan service to link.'), 'ignore' => Tool::bool('Ignore this resource.')], ['uuid'], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $item = Discovery::find((string) $a['uuid']);
                    if (filled($a['service'] ?? null)) {
                        $service = Service::query()->where('name', $a['service'])->first() ?? throw new ToolException("There is no service '{$a['service']}'.");
                        Discovery::link($item['uuid'], $item['kind'], $service);

                        return ['linked' => $service->name];
                    }
                    Discovery::ignore($item['uuid'], $item['kind'], (bool) ($a['ignore'] ?? false));

                    return ['ignored' => (bool) ($a['ignore'] ?? false)];
                })),

            new Tool('coolify_create_service', 'Make a LabMan service from a Coolify resource', 'Creates a service prefilled from the resource (override any value) and links them. Nothing is pushed to NPM or AdGuard.',
                $resource + ['name' => Tool::str('Service name.'), 'server_id' => Tool::int('LabMan server id.'), 'port' => Tool::int('Port.'), 'scheme' => Tool::str('http or https.', ['http', 'https']), 'domain' => Tool::str('Domain.'), 'health_path' => Tool::str('Health check path.')],
                ['uuid'], 'admin', false, false, fn (array $a) => self::guard(function () use ($a) {
                    $item = Discovery::find((string) $a['uuid']);
                    $values = array_diff_key($a, ['uuid' => 1]) + [
                        'name' => $item['name'], 'server_id' => $item['server_id'], 'port' => $item['ports'][0] ?? null,
                        'scheme' => $item['scheme'], 'domain' => $item['domains'][0] ?? null, 'health_path' => $item['health_path'],
                    ];
                    try {
                        return ['created' => Discovery::createService($item['uuid'], $item['kind'], $values)->name];
                    } catch (\Illuminate\Validation\ValidationException $e) {
                        throw new ToolException(implode(' ', $e->validator->errors()->all()));
                    }
                })),

            new Tool('deploy_apps_list', 'List tracked apps', 'The Coolify apps LabMan watches: repository, branch, mode, deployed and newest commit, commits waiting and state.',
                [], [], 'admin', true, false, fn () => ['apps' => TrackedApp::query()->orderBy('name')->get()->map(fn ($a) => self::present($a))->values()]),

            new Tool('deploy_history', 'Deployment history of an app', 'The recorded deployments of one tracked app, newest first.',
                $app, ['app'], 'admin', true, false, fn (array $a) => ['deployments' => self::app($a)->deployments()->limit(30)->get()->map(fn ($d) => [
                    'commit' => $d->commit, 'message' => $d->message, 'status' => $d->status, 'trigger' => $d->trigger, 'url' => $d->url,
                    'started_at' => $d->started_at?->toIso8601String(), 'finished_at' => $d->finished_at?->toIso8601String(),
                ])->values()]),

            new Tool('deploy_app_track', 'Track a Coolify app', 'Start watching a Coolify application (manual mode). Records what Coolify last deployed and deploys nothing.',
                $resource + ['name' => Tool::str('Name to show.'), 'repository' => Tool::str('GitHub repository, org/name. Default: what Coolify says.'), 'branch' => Tool::str('Branch. Default: what Coolify says.')], ['uuid'], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $found = collect(app(CoolifyClient::class)->list('applications'))->firstWhere('uuid', $a['uuid']) ?? throw new ToolException('Coolify has no application with that id.');

                    return ['app' => self::present(Deployer::track((string) $a['uuid'], (string) ($a['name'] ?? $found['name'] ?? ''), (string) ($a['repository'] ?? $found['git_repository'] ?? ''), (string) ($a['branch'] ?? $found['git_branch'] ?? '')))];
                })),

            new Tool('deploy_app_untrack', 'Stop tracking an app', 'LabMan forgets the app and its recorded history. Coolify is not changed.',
                $app, ['app'], 'admin', false, true, function (array $a) {
                    $found = self::app($a);
                    $found->delete();

                    return ['untracked' => $found->name];
                }),

            new Tool('deploy_app_update', 'Change branch or mode', 'Change a tracked app. Turning mode to auto when it is behind deploys the newest commit, so it needs confirm true (ask the user first). A branch change puts it back to manual.',
                $app + ['mode' => Tool::str('auto or manual.', ['auto', 'manual']), 'branch' => Tool::str('Branch.'), 'confirm' => Tool::bool('The user agreed that auto mode may deploy now.')], ['app'], 'admin', false, true,
                fn (array $a) => self::guard(function () use ($a) {
                    $found = self::app($a);
                    Deployer::change($found, $a['mode'] ?? null, $a['branch'] ?? null, ($a['confirm'] ?? false) === true);

                    return ['app' => self::present($found->refresh())];
                })),

            new Tool('deploy_app_deploy', 'Deploy an app now', 'CHANGES WHAT IS RUNNING: asks Coolify to deploy the newest commit of the app\'s branch. Show the user the waiting commits first and set confirm only after they agree.',
                $app + ['confirm' => Tool::bool('Must be true: the user approved.')], ['app', 'confirm'], 'admin', false, true,
                fn (array $a, McpContext $ctx) => self::guard(function () use ($a, $ctx) {
                    if (($a['confirm'] ?? false) !== true) {
                        throw new ToolException('Not deployed: set confirm to true only after the user approved.');
                    }
                    $d = Deployer::deploy(self::app($a), $ctx->label());

                    return ['deployment' => ['commit' => $d->commit, 'status' => $d->status, 'coolify_uuid' => $d->coolify_uuid]];
                })),
        ];
    }

    private static function app(array $a): TrackedApp
    {
        return TrackedApp::query()->where('uuid', (string) $a['app'])->orWhere('name', (string) $a['app'])->first()
            ?? throw new ToolException("There is no tracked app '{$a['app']}'. Use deploy_apps_list.");
    }

    private static function guard(Closure $work): mixed
    {
        try {
            return $work();
        } catch (CoolifyException $e) {
            throw new ToolException($e->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private static function present(TrackedApp $a): array
    {
        return [
            'name' => $a->name, 'uuid' => $a->uuid, 'repository' => $a->repository, 'branch' => $a->branch, 'mode' => $a->mode, 'state' => $a->state(),
            'deployed_commit' => $a->deployed_commit, 'newest_commit' => $a->latest_commit, 'waiting' => $a->waiting, 'waiting_commits' => $a->waiting_commits ?? [],
            'problem' => $a->error, 'checked_at' => $a->checked_at?->toIso8601String(),
        ];
    }
}
