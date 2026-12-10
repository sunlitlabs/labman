<?php

namespace App\Scripts;

use App\Inventory\Slug;
use App\Models\Server;
use Illuminate\Support\Collection;

/** Which machines a run aims at: individual servers and groups, taken from LabMan's own server list. */
final class Targets
{
    /** @return array{groups: list<array{name: string, count: int}>, servers: list<array{id: int, name: string, group: ?string, address: string, zone: ?string}>} */
    public static function choices(): array
    {
        $servers = Server::query()->with('zone')->orderBy('group')->orderBy('name')->get();
        $groups = [];
        foreach ($servers as $s) {
            if ($s->group) {
                $g = Slug::group($s->group);
                $groups[$g] = ($groups[$g] ?? 0) + 1;
            }
        }
        ksort($groups);

        return [
            'groups' => array_map(fn ($name, $count) => ['name' => (string) $name, 'count' => $count], array_keys($groups), array_values($groups)),
            'servers' => $servers->map(fn (Server $s) => ['id' => $s->id, 'name' => $s->name, 'group' => $s->group ? Slug::group($s->group) : null, 'address' => $s->address, 'zone' => $s->zone?->name])->all(),
        ];
    }

    /**
     * The machines named by ids, names and groups, each once, in name order.
     *
     * @param  list<int|string>  $servers  ids, or names
     * @param  list<string>  $groups
     * @return Collection<int, Server>
     *
     * @throws ScriptException when nothing was chosen, or something named does not exist
     */
    public static function resolve(array $servers = [], array $groups = []): Collection
    {
        $found = collect();

        foreach ($servers as $ref) {
            $server = is_numeric($ref) ? Server::find((int) $ref) : Server::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $ref))])->first();
            $server ?? throw new ScriptException("There is no server '{$ref}'.");
            $found->put($server->id, $server);
        }

        if ($groups !== []) {
            $all = Server::query()->whereNotNull('group')->get();
            foreach ($groups as $group) {
                $members = $all->filter(fn (Server $s) => Slug::group($s->group) === Slug::group((string) $group));
                if ($members->isEmpty()) {
                    throw new ScriptException("There is no group '{$group}' (or it has no servers).");
                }
                foreach ($members as $m) {
                    $found->put($m->id, $m);
                }
            }
        }

        if ($found->isEmpty()) {
            throw new ScriptException('Choose at least one server or group to run on.');
        }

        return $found->sortBy(fn (Server $s) => mb_strtolower($s->name))->values();
    }

    /** "web1, web2 and group docker" for the audit trail. @param Collection<int, Server> $servers @param list<string> $groups */
    public static function label(Collection $servers, array $groups = []): string
    {
        $parts = $groups ? array_map(fn ($g) => 'group '.$g, $groups) : [];
        if (! $groups || $servers->count() <= 6) {
            $parts = [...$parts, ...$servers->pluck('name')->take(6)->all()];
        }

        return mb_substr(implode(', ', $parts).' ('.$servers->count().')', 0, 300);
    }
}
