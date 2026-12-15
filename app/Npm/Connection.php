<?php

namespace App\Npm;

use App\Models\Credential;
use App\Models\Setting;
use App\Models\Zone;
use App\Support\Vault;
use App\Support\Zones;

/**
 * The saved Nginx Proxy Manager logins, one per zone (the default zone keeps the original, single-proxy keys).
 * The login is a vault credential (encrypted with the application key); the password is never
 * shown again, never exported to YAML and never returned by an MCP tool.
 *
 * Every method takes an optional zone; none means the default zone, so single-proxy callers are unchanged.
 */
final class Connection
{
    private const FIELDS = ['url', 'credential', 'verify_tls'];

    /** @return list<string> the setting keys of one zone's login */
    private static function keys(?Zone $zone): array
    {
        $zone ??= Zones::default();
        $prefix = $zone === null || $zone->is_default ? 'npm.' : 'npm.z'.$zone->id.'.';

        return array_map(fn ($f) => $prefix.$f, self::FIELDS);
    }

    public static function exists(?Zone $zone = null): bool
    {
        return self::get($zone) !== null;
    }

    /** Does any zone have a login? (What decides whether NPM features are on at all.) */
    public static function anyExists(): bool
    {
        return self::connectedZones() !== [];
    }

    /** The zones that have a readable login, most trusted first. @return list<Zone> */
    public static function connectedZones(): array
    {
        return Zones::all()->filter(fn (Zone $z) => self::exists($z))->values()->all();
    }

    /** @return array{url: string, email: string, password: string, verify_tls: bool}|null */
    public static function get(?Zone $zone = null): ?array
    {
        [$url, $credential, $verify] = self::keys($zone);
        $rows = Setting::query()->whereIn('key', [$url, $credential, $verify])->pluck('value', 'key');
        $login = Vault::find($rows[$credential] ?? null);

        if (! isset($rows[$url]) || $login === null || blank($login->username)) {
            return null;
        }

        return ['url' => $rows[$url], 'email' => $login->username, 'password' => $login->secret, 'verify_tls' => ($rows[$verify] ?? '1') === '1'];
    }

    /** The vault credential a zone's proxy signs in with. */
    public static function credentialId(?Zone $zone = null): ?int
    {
        $id = Setting::query()->whereKey(self::keys($zone)[1])->value('value');

        return $id === null ? null : (int) $id;
    }

    /** What is safe to display: no password. @return array{url: string, email: string, verify_tls: bool}|null */
    public static function summary(?Zone $zone = null): ?array
    {
        $c = self::get($zone);

        return $c ? ['url' => $c['url'], 'email' => $c['email'], 'verify_tls' => $c['verify_tls']] : null;
    }

    public static function save(string $url, string $email, string $password, bool $verifyTls, ?Zone $zone = null): void
    {
        $name = 'Nginx Proxy Manager'.($zone !== null && ! $zone->is_default ? " ({$zone->name})" : '');

        self::saveWith($url, Vault::keep(self::credentialId($zone), $name, $email, $password), $verifyTls, $zone);
    }

    public static function saveWith(string $url, Credential $login, bool $verifyTls, ?Zone $zone = null): void
    {
        [$kUrl, $kCredential, $kVerify] = self::keys($zone);

        foreach ([$kUrl => $url, $kCredential => (string) $login->id, $kVerify => $verifyTls ? '1' : '0'] as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Vault::used($login, $url);
    }

    public static function forget(?Zone $zone = null): void
    {
        Setting::query()->whereIn('key', self::keys($zone))->delete();

        if (! self::anyExists()) {
            NpmAuto::forget(); // the automatic-update switch and its last result belong to "NPM is connected at all"
        }
    }

    /**
     * Normalise and validate the base URL an admin typed: http(s), a valid host or IP,
     * optional port, no credentials, no path. Returns the cleaned URL.
     *
     * @throws NpmException
     */
    public static function cleanUrl(string $url): string
    {
        try {
            return \App\Support\BaseUrl::origin($url, 'http://192.0.2.5:81');
        } catch (\InvalidArgumentException $e) {
            throw new NpmException($e->getMessage());
        }
    }
}
