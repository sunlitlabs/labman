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

/** Coolify deployments and discovery over MCP. Tokens can be set here but are never returned. */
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

            new Tool('coolify_set_connection', 'Connect Coolify and GitHub', 'Save Coolify\'s address, its API token (only the read and deploy abilities) and a read-only GitHub token, then test Coolify. Omitted values keep what is saved, but a new address needs its token again. Tokens are stored encrypted and never returned: do not repeat them back.',
                [
                    'url' => Tool::str('Coolify\'s address, e.g. https://coolify.example.com.'),
                    'token' => Tool::str('Coolify API token.'),
                    'github_token' => Tool::str('GitHub fine-grained token with read-only Contents on the repositories.'),
                    'token_credential' => Tool::str('Name of a vault credential holding the Coolify token, instead of token.'),
                    'github_credential' => Tool::str('Name of a vault credential holding the GitHub token, instead of github_token.'),
                    'confirm' => Tool::bool('The user agreed to send a saved credential to a new address.'),
                    'verify_tls' => Tool::bool('Verify Coolify\'s certificate.'),
                    'interval' => Tool::int('Seconds between branch checks, 5 to 3600.'),
                ], [], 'admin', false, false, fn (array $a) => self::guard(function () use ($a) {
                    $url = (string) ($a['url'] ?? Connection::url() ?? '');
                    if ($url === '' || strlen($url) > 300 || strlen((string) ($a['token'] ?? '')) > 500 || strlen((string) ($a['github_token'] ?? '')) > 500) {
                        throw new ToolException('Give Coolify\'s address (up to 300 characters) and tokens of up to 500 characters.');
                    }
                    $ok = ($a['confirm'] ?? false) === true;
                    Connection::save($url, $a['token'] ?? null, $a['github_token'] ?? null, (bool) ($a['verify_tls'] ?? Connection::verifyTls()), (int) ($a['interval'] ?? Connection::interval()),
                        filled($a['token_credential'] ?? null) ? VaultTools::pick((string) $a['token_credential'], $url, $ok) : null,
                        filled($a['github_credential'] ?? null) ? VaultTools::pick((string) $a['github_credential'], 'https://api.github.com', $ok) : null);
                    $client = app(CoolifyClient::class);
                    try {
                        $version = $client->version();
                        $client->list('applications');
                    } catch (CoolifyException $e) {
                        throw new ToolException('Saved, but the test failed: '.$e->getMessage());
                    }

                    return ['connected' => true, 'url' => Connection::url(), 'version' => $version, 'github_token_saved' => Connection::githubToken() !== null];
                })),

            new Tool('coolify_remove_connection', 'Disconnect Coolify', 'Forget the Coolify address and both tokens. Tracked apps are kept but no longer checked.',
                [], [], 'admin', false, true, function () {
                    Connection::forget();

                    return ['connected' => false];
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

            new Tool('deploy_app_check', 'Check an app now', 'Look at the app\'s branch right away instead of waiting. An app in auto mode may deploy as a result.',
                $app, ['app'], 'admin', false, false, fn (array $a) => self::guard(function () use ($a) {
                    $found = self::app($a);
                    $found->update(['etag' => null]);
                    Deployer::check($found);

                    return ['app' => self::present($found->refresh())];
                })),

            new Tool('deploy_app_track', 'Track a Coolify app', 'Start watching a Coolify application (manual mode). Records what Coolify last deployed and deploys nothing.',
                $resource + ['name' => Tool::str('Name to show.'), 'repository' => Tool::str('GitHub repository, org/name. Default: what Coolify says.'), 'branch' => Tool::str('Branch. Default: what Coolify says.'), 'service' => Tool::str('Name of the LabMan service this app deploys. Default: the one that matches by domain or server and port.')], ['uuid'], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $found = collect(app(CoolifyClient::class)->list('applications'))->firstWhere('uuid', $a['uuid']) ?? throw new ToolException('Coolify has no application with that id.');

                    $service = null;
                    if (filled($a['service'] ?? null)) {
                        $service = Service::query()->where('name', (string) $a['service'])->first() ?? throw new ToolException("There is no service '{$a['service']}'.");
                    }
                    $tracked = Deployer::track((string) $a['uuid'], (string) ($a['name'] ?? $found['name'] ?? ''), (string) ($a['repository'] ?? $found['git_repository'] ?? ''), (string) ($a['branch'] ?? $found['git_branch'] ?? ''));
                    $service ??= Service::find(Discovery::serviceMatches([$found])[$tracked->uuid] ?? null);
                    if ($service !== null) {
                        Discovery::assign($tracked->uuid, $service);
                    }

                    return ['app' => self::present($tracked)];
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

            new Tool('deploy_apps_with_updates', 'Apps with updates waiting', 'The tracked apps whose branch has commits Coolify has not deployed yet, with the commits waiting. Look here before offering to deploy.',
                [], [], 'admin', true, false, fn () => ['apps' => TrackedApp::query()->behind()->orderBy('name')->get()->map(fn ($a) => self::present($a))->values()]),

            new Tool('deploy_apps_deploy', 'Deploy several apps now', 'CHANGES WHAT IS RUNNING: asks Coolify to deploy the newest commit of each named app, or of every app with updates waiting (all true). Each app is asked separately and the answer says which started and which could not. Show the user the apps and their waiting commits first and set confirm only after they agree.',
                ['apps' => Tool::strs('Names or Coolify application ids of the tracked apps.'), 'all' => Tool::bool('Every app that has updates waiting, instead of a list.'), 'confirm' => Tool::bool('Must be true: the user approved.')], ['confirm'], 'admin', false, true,
                function (array $a, McpContext $ctx) {
                    if (($a['confirm'] ?? false) !== true) {
                        throw new ToolException('Not deployed: set confirm to true only after the user approved.');
                    }
                    if (($a['all'] ?? false) === true) {
                        $apps = TrackedApp::query()->behind()->orderBy('name')->get();
                    } else {
                        $names = array_values(array_filter((array) ($a['apps'] ?? [])));
                        if ($names === []) {
                            throw new ToolException('Name the apps to deploy, or set all to true.');
                        }
                        $apps = collect($names)->map(fn ($n) => self::app(['app' => $n]));
                    }

                    $started = [];
                    $failed = [];
                    foreach ($apps as $found) {
                        try {
                            $d = Deployer::deploy($found, $ctx->label());
                            $started[] = ['app' => $found->name, 'commit' => $d->commit, 'status' => $d->status];
                        } catch (CoolifyException $e) {
                            $failed[] = ['app' => $found->name, 'problem' => $e->getMessage()];
                        }
                    }

                    return ['started' => $started, 'failed' => $failed];
                }),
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
            'name' => $a->name, 'services' => $a->services()->pluck('name')->all(), 'uuid' => $a->uuid, 'repository' => $a->repository, 'branch' => $a->branch, 'mode' => $a->mode, 'state' => $a->state(),
            'deployed_commit' => $a->deployed_commit, 'newest_commit' => $a->latest_commit, 'waiting' => $a->waiting, 'waiting_commits' => $a->waiting_commits ?? [],
            'problem' => $a->error, 'checked_at' => $a->checked_at?->toIso8601String(),
        ];
    }
}
