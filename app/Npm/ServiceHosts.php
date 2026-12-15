<?php

namespace App\Npm;

use App\Models\ManagedHost;
use App\Models\Mirror;
use App\Models\ProxyLog;
use App\Models\Service;
use App\Models\Zone;
use App\Support\Zones;

/**
 * The proxy hosts LabMan created for one service (its own, and mirrors of it in other zones), so deleting the service
 * can take them out of NPM too. Only hosts LabMan recorded creating are listed, and removal goes through the same
 * plan as a previewed push, so a host that was renamed or is still wanted is left alone.
 */
final class ServiceHosts
{
    /** @return list<array{zone: Zone, kind: string, record: int, domain: string, host_id: int}> */
    public static function of(Service $service): array
    {
        $zones = Zones::all()->keyBy('id');
        $zone = Zones::of($service);
        $ids = array_values(array_filter([$service->npm_host_id, $service->npm_public_host_id]));
        $out = [];

        if ($zone !== null && $ids !== []) {
            foreach (ManagedHost::query()->where('zone_id', $zone->id)->whereIn('host_id', $ids)->orderBy('domain')->get() as $m) {
                $out[] = ['zone' => $zone, 'kind' => 'host', 'record' => $m->id, 'domain' => $m->domain, 'host_id' => $m->host_id];
            }
        }
        foreach (Mirror::query()->where('service_id', $service->id)->whereNotNull('npm_host_id')->orderBy('domain')->get() as $m) {
            if ($zones->has($m->zone_id)) {
                $out[] = ['zone' => $zones[$m->zone_id], 'kind' => 'mirror', 'record' => $m->id, 'domain' => $m->domain, 'host_id' => $m->npm_host_id];
            }
        }

        return $out;
    }

    /**
     * Take these out of NPM. Call after the service is gone, so that nothing asks for them any more.
     *
     * @param  list<array{zone: Zone, kind: string, record: int, domain: string, host_id: int}>  $hosts  from of()
     * @return array{deleted: list<string>, left: list<string>} names, and for those left in place the reason
     */
    public static function remove(array $hosts, ?string $who = null): array
    {
        $deleted = [];
        $left = [];

        foreach (collect($hosts)->groupBy(fn (array $h) => $h['zone']->id) as $group) {
            $zone = $group->first()['zone'];
            if (! Connection::exists($zone)) {
                foreach ($group as $h) {
                    $left[] = "{$h['domain']} (the {$zone->name} proxy is not connected)";
                }

                continue;
            }

            try {
                $sync = new NpmSync(NpmClient::fromStored($zone), $zone);
                $keys = $group->mapWithKeys(fn (array $h) => [$h['kind'].'-orphan:'.$h['record'] => $h['domain']]);
                $selected = [];
                foreach ($sync->pushPlan() as $item) {
                    if ($item['action'] === 'delete' && $keys->has($item['key'])) {
                        $selected[$item['key']] = $item['fingerprint'];
                    }
                }
                $results = $selected === [] ? [] : $sync->applyPush($selected)['results'];
                ProxyLog::record($zone, 'preview', $results, $who);
                $failed = collect($results)->where('outcome', 'failed')->pluck('message')->first();

                foreach ($keys as $key => $domain) {
                    $model = str_starts_with($key, 'mirror') ? Mirror::class : ManagedHost::class;
                    if (! isset($selected[$key])) {
                        $left[] = "{$domain} (changed in NPM, or something else still uses it)";
                    } elseif ($model::query()->whereKey((int) substr($key, strpos($key, ':') + 1))->exists()) {
                        $left[] = "{$domain} (".($failed ?? 'NPM did not delete it').')';
                    } else {
                        $deleted[] = $domain;
                    }
                }
            } catch (NpmException $e) {
                foreach ($group as $h) {
                    $left[] = "{$h['domain']} ({$e->getMessage()})";
                }
            }
        }

        return ['deleted' => $deleted, 'left' => $left];
    }
}
