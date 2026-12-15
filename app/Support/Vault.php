<?php

namespace App\Support;

use App\Models\Credential;
use App\Models\Setting;
use App\Models\Zone;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Named credentials that connections point at. A connection stores only the credential's id (in a
 * setting, its "slot"), so changing a credential changes it everywhere it is used.
 */
final class Vault
{
    /** The setting keys that hold a credential id, besides one per zone for Nginx Proxy Manager. */
    private const SLOTS = [
        'npm.credential' => 'Nginx Proxy Manager',
        'adguard.credential' => 'AdGuard Home',
        'coolify.token_credential' => 'Coolify API',
        'coolify.github_credential' => 'GitHub (deployments)',
        'scripts.credential' => 'Scripts repository',
    ];

    /** The readable credential with this id, or null (none chosen, deleted, or the application key changed). */
    public static function find(int|string|null $id): ?Credential
    {
        $credential = filled($id) ? Credential::query()->find((int) $id) : null;

        try {
            $credential?->getAttribute('secret');
            $credential?->getAttribute('username');
        } catch (DecryptException) {
            return null;
        }

        return $credential;
    }

    /**
     * The credential for values somebody typed into a connection: one that already holds them, else the
     * connection's own credential updated (when nothing else uses it), else a new one.
     */
    public static function keep(int|string|null $current, string $name, ?string $username, string $secret): Credential
    {
        $username = filled($username) ? $username : null;
        $same = fn (?Credential $c) => $c !== null && $c->username === $username && $c->secret === $secret;

        $now = self::find($current);
        if ($same($now)) {
            return $now;
        }
        foreach (Credential::query()->orderBy('id')->pluck('id') as $id) {
            if ($same($other = self::find($id))) {
                return $other;
            }
        }
        if ($now !== null && count(self::uses()[$now->id] ?? []) <= 1) {
            $now->update(['username' => $username, 'secret' => $secret, 'hosts' => []]);

            return $now;
        }

        $free = $name;
        for ($n = 2; Credential::query()->where('name', $free)->exists(); $n++) {
            $free = "{$name} {$n}";
        }

        return Credential::create(['name' => $free, 'username' => $username, 'secret' => $secret]);
    }

    /** Where each credential is used. @return array<int, list<string>> */
    public static function uses(): array
    {
        $out = [];
        foreach (Setting::query()->where('key', 'like', '%credential')->pluck('value', 'key') as $key => $id) {
            $label = self::SLOTS[$key] ?? null;
            if ($label === null && preg_match('/^npm\.z(\d+)\.credential$/', $key, $m)) {
                $label = 'Nginx Proxy Manager ('.(Zone::find((int) $m[1])?->name ?? 'removed zone').')';
            }
            if ($label !== null) {
                $out[(int) $id][] = $label;
            }
        }

        return $out;
    }

    /** Remember that the credential was sent to this address. */
    public static function used(Credential $credential, string $url): void
    {
        $host = self::host($url);
        if ($host !== null && ! in_array($host, $credential->hosts ?? [], true)) {
            $credential->update(['hosts' => [...($credential->hosts ?? []), $host]]);
        }
    }

    /** Has it never been used, or already been sent to this address? */
    public static function knows(Credential $credential, string $url): bool
    {
        return ($credential->hosts ?? []) === [] || in_array(self::host($url), $credential->hosts, true);
    }

    private static function host(string $url): ?string
    {
        $parts = parse_url($url);

        return isset($parts['host']) ? mb_strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
    }
}
