<?php

namespace App\Coolify;

use App\Domain\ServiceInput;
use App\Models\CoolifyLink;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Support\Facades\Validator;

/** What Coolify is running, and how it lines up with the services LabMan knows. Nothing is changed automatically. */
final class Discovery
{
    /**
     * Applications, services and databases, each with its link state and, when unlinked, a suggested match.
     *
     * @return list<array<string, mixed>>
     */
    public static function resources(): array
    {
        $client = app(CoolifyClient::class);
        $links = CoolifyLink::query()->with('service')->get()->keyBy('uuid');
        $services = Service::query()->with('server')->get();
        $servers = Server::query()->get();
        $out = [];

        foreach (['application' => 'applications', 'service' => 'services', 'database' => 'databases'] as $kind => $path) {
            foreach ($client->list($path) as $r) {
                $item = self::describe($kind, $r);
                if ($item === null) {
                    continue;
                }
                $link = $links[$item['uuid']] ?? null;
                $item['state'] = $link?->ignored ? 'ignored' : ($link?->service ? 'linked' : 'unlinked');
                $item['service'] = $link?->service;
                $item['server_id'] = self::serverFor($item, $servers)?->id;
                $item['suggestion'] = $item['state'] === 'unlinked' ? self::suggest($item, $services, $links->pluck('service_id')->filter()->all()) : null;
                $out[] = $item;
            }
        }
        usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    public static function find(string $uuid): array
    {
        return collect(self::resources())->firstWhere('uuid', $uuid) ?? throw new CoolifyException('Coolify no longer lists that resource.');
    }

    /**
     * The service each application probably is: the one already linked, else an unlinked one with the same domain,
     * or the same server and port.
     *
     * @param  list<array<string, mixed>>  $applications  as Coolify lists them
     * @return array<string, int> Coolify id => service id
     */
    public static function serviceMatches(array $applications): array
    {
        $links = CoolifyLink::query()->whereNotNull('service_id')->pluck('service_id', 'uuid')->all();
        $services = Service::query()->with('server')->get();
        $servers = Server::query()->get();
        $out = [];

        foreach ($applications as $application) {
            $item = self::describe('application', $application);
            if ($item === null) {
                continue;
            }
            $item['server_id'] = self::serverFor($item, $servers)?->id;
            $id = $links[$item['uuid']] ?? self::suggest($item, $services, array_values(array_merge($links, $out)))?->id;
            if ($id !== null) {
                $out[$item['uuid']] = (int) $id;
            }
        }

        return $out;
    }

    /** Which service an application deploys; null unties it. Only LabMan's own record changes. */
    public static function assign(string $uuid, ?Service $service): void
    {
        if ($service !== null) {
            self::link($uuid, 'application', $service);
        } else {
            CoolifyLink::query()->where('uuid', $uuid)->delete();
        }
    }

    /** @param array<string, mixed> $item */
    private static function serverFor(array $item, $servers): ?Server
    {
        return $servers->first(fn (Server $s) => $item['server_ip'] !== null && $s->address === $item['server_ip'])
            ?? $servers->first(fn (Server $s) => $item['server'] !== null && mb_strtolower($s->name) === mb_strtolower($item['server']));
    }

    /** Link a resource to an existing service (the service itself is not touched). */
    public static function link(string $uuid, string $kind, Service $service): void
    {
        CoolifyLink::query()->updateOrCreate(['uuid' => $uuid], ['kind' => $kind, 'service_id' => $service->id, 'ignored' => false]);
    }

    public static function ignore(string $uuid, string $kind, bool $ignored): void
    {
        if ($ignored) {
            CoolifyLink::query()->updateOrCreate(['uuid' => $uuid], ['kind' => $kind, 'service_id' => null, 'ignored' => true]);
        } else {
            CoolifyLink::query()->where('uuid', $uuid)->delete();
        }
    }

    /**
     * Make a LabMan service from a resource, with the values the person confirmed. Nothing goes to NPM or AdGuard.
     *
     * @param  array<string, mixed>  $in
     * @throws CoolifyException|\Illuminate\Validation\ValidationException
     */
    public static function createService(string $uuid, string $kind, array $in): Service
    {
        if (CoolifyLink::query()->where('uuid', $uuid)->whereNotNull('service_id')->exists()) {
            throw new CoolifyException('That resource already has a LabMan service.');
        }
        $data = ServiceInput::prepare(array_filter([
            'name' => $in['name'] ?? null, 'server_id' => $in['server_id'] ?? null, 'port' => $in['port'] ?? null,
            'scheme' => $in['scheme'] ?? 'http', 'health_path' => $in['health_path'] ?? null, 'domain' => $in['domain'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));
        $valid = Validator::make($data, ServiceInput::rules())->validate();

        $service = Service::create($valid);
        self::link($uuid, $kind, $service);

        return $service;
    }

    /** @return ?array<string, mixed> */
    private static function describe(string $kind, array $r): ?array
    {
        $uuid = (string) ($r['uuid'] ?? '');
        if ($uuid === '') {
            return null;
        }
        $domains = [];
        $scheme = 'http';
        $fqdns = (string) ($r['fqdn'] ?? '');
        foreach ((array) ($r['applications'] ?? []) as $sub) { // a Coolify "service" keeps its domains on its parts
            $fqdns .= ','.($sub['fqdn'] ?? '');
        }
        foreach (array_filter(array_map('trim', explode(',', $fqdns))) as $url) {
            $host = parse_url(str_contains($url, '://') ? $url : 'http://'.$url, PHP_URL_HOST);
            if (! $host || preg_match('/(^|\.)(sslip\.io|nip\.io|traefik\.me)$/i', $host)) {
                continue; // placeholder names Coolify invents
            }
            $domains[] = mb_strtolower($host);
            if (str_starts_with($url, 'https://')) {
                $scheme = 'https';
            }
        }

        $ports = [];
        foreach (explode(',', (string) ($r['ports_mappings'] ?? '')) as $m) {
            if (preg_match('/^\s*(?:[\d.]+:)?(\d+):\d+/', $m, $x)) {
                $ports[] = (int) $x[1]; // the port on the machine
            }
        }
        if ($ports === []) {
            foreach (explode(',', (string) ($r['ports_exposes'] ?? '')) as $p) {
                if ((int) $p > 0) {
                    $ports[] = (int) $p;
                }
            }
        }

        $server = $r['destination']['server'] ?? $r['server'] ?? [];
        $ip = $server['ip'] ?? null;

        return [
            'uuid' => $uuid, 'kind' => $kind, 'name' => (string) ($r['name'] ?? $uuid), 'status' => (string) ($r['status'] ?? ''),
            'server' => $server['name'] ?? null, 'server_ip' => in_array($ip, [null, 'host.docker.internal'], true) ? null : $ip,
            'ports' => array_values(array_unique($ports)), 'domains' => array_values(array_unique($domains)), 'scheme' => $scheme,
            'health_path' => ($r['health_check_enabled'] ?? false) ? ($r['health_check_path'] ?? null) : null,
            'repository' => Deployer::repository((string) ($r['git_repository'] ?? '')), 'branch' => $r['git_branch'] ?? null,
        ];
    }

    private static function suggest(array $item, $services, array $taken): ?Service
    {
        $free = $services->reject(fn (Service $s) => in_array($s->id, $taken, true));

        return $free->first(fn (Service $s) => array_intersect($item['domains'], array_filter([mb_strtolower((string) $s->domain), mb_strtolower((string) $s->public_domain)])) !== [])
            ?? $free->first(fn (Service $s) => $item['server_id'] !== null && $s->server_id === $item['server_id'] && in_array((int) $s->port, $item['ports'], true));
    }
}
