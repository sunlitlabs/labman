<?php

namespace App\Support;

use App\Models\Zone;

/**
 * The firewall ladder the zones imply: a client in a zone may reach its own zone's proxy and the proxies of every
 * less-trusted zone (a lower level), and nothing above it. LabMan lists the rules to compare with your firewall, and
 * can test what is reachable from where LabMan itself runs. It never changes a firewall.
 */
final class Ladder
{
    /**
     * One row per client zone: the proxies it may reach and the ones it must not.
     *
     * @return list<array{zone: string, level: int, proxy: ?string, allow: list<array{zone: string, proxy: ?string}>, deny: list<array{zone: string, proxy: ?string}>}>
     */
    public static function matrix(): array
    {
        $zones = Zone::query()->orderByDesc('level')->orderBy('name')->get();
        $row = fn (Zone $z) => ['zone' => $z->name, 'proxy' => filled($z->proxy_address) ? $z->proxy_address : null];

        return $zones->map(fn (Zone $from) => [
            'zone' => $from->name, 'level' => $from->level, 'proxy' => filled($from->proxy_address) ? $from->proxy_address : null,
            'allow' => $zones->filter(fn (Zone $to) => $to->id === $from->id || $to->level < $from->level)->map($row)->values()->all(),
            'deny' => $zones->filter(fn (Zone $to) => $to->id !== $from->id && $to->level >= $from->level)->map($row)->values()->all(),
        ])->all();
    }

    /**
     * Can a connection to each zone's proxy be opened from here? Only what the firewall lets LabMan's own zone reach
     * is meaningful: compare it with that zone's row of the matrix.
     *
     * @param  ?callable(string, int): bool  $connect  host, port -> reachable (replaceable in tests)
     * @return list<array{zone: string, proxy: ?string, reachable: ?bool}>
     */
    public static function probe(?callable $connect = null, int $port = 443): array
    {
        $connect ??= function (string $host, int $port): bool {
            $s = @stream_socket_client('tcp://'.(str_contains($host, ':') && ! str_starts_with($host, '[') ? '['.$host.']' : $host).':'.$port, $errno, $err, 2);
            if ($s === false) {
                return false;
            }
            fclose($s);

            return true;
        };

        return Zone::query()->orderByDesc('level')->orderBy('name')->get()->map(fn (Zone $z) => [
            'zone' => $z->name, 'proxy' => filled($z->proxy_address) ? $z->proxy_address : null,
            'reachable' => filled($z->proxy_address) ? $connect((string) $z->proxy_address, $port) : null,
        ])->all();
    }
}
