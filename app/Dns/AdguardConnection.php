<?php

namespace App\Dns;

use App\Models\Credential;
use App\Models\Setting;
use App\Support\BaseUrl;
use App\Support\Vault;

/**
 * The saved AdGuard Home login (one resolver: the "inside" one of the DNS plan). It is a vault credential
 * (encrypted); the password is never shown again, never exported and never returned by an MCP tool.
 * AdGuard Home can run without a login, so both may be empty.
 */
final class AdguardConnection
{
    private const KEYS = ['adguard.url', 'adguard.credential', 'adguard.verify_tls'];

    public static function exists(): bool
    {
        return self::get() !== null;
    }

    /** @return array{url: string, username: string, password: string, verify_tls: bool}|null */
    public static function get(): ?array
    {
        $rows = Setting::query()->whereIn('key', self::KEYS)->pluck('value', 'key');
        $login = Vault::find($rows['adguard.credential'] ?? null);

        // A login that was chosen but cannot be read is not the same as AdGuard Home having none.
        if (! isset($rows['adguard.url']) || (isset($rows['adguard.credential']) && $login === null)) {
            return null;
        }

        return ['url' => $rows['adguard.url'], 'username' => (string) $login?->username, 'password' => (string) $login?->secret, 'verify_tls' => ($rows['adguard.verify_tls'] ?? '1') === '1'];
    }

    public static function credentialId(): ?int
    {
        $id = Setting::query()->whereKey('adguard.credential')->value('value');

        return $id === null ? null : (int) $id;
    }

    /** What is safe to display: no password. @return array{url: string, username: string, verify_tls: bool}|null */
    public static function summary(): ?array
    {
        $c = self::get();

        return $c ? ['url' => $c['url'], 'username' => $c['username'], 'verify_tls' => $c['verify_tls']] : null;
    }

    public static function save(string $url, string $username, string $password, bool $verifyTls): void
    {
        $login = $username === '' && $password === '' ? null : Vault::keep(self::credentialId(), 'AdGuard Home', $username, $password);

        self::saveWith($url, $login, $verifyTls);
    }

    public static function saveWith(string $url, ?Credential $login, bool $verifyTls): void
    {
        foreach (['adguard.url' => $url, 'adguard.verify_tls' => $verifyTls ? '1' : '0'] as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        if ($login === null) {
            Setting::query()->whereKey('adguard.credential')->delete();

            return;
        }
        Setting::query()->updateOrCreate(['key' => 'adguard.credential'], ['value' => (string) $login->id]);
        Vault::used($login, $url);
    }

    public static function forget(): void
    {
        Setting::query()->whereIn('key', self::KEYS)->delete();
    }

    /** @throws AdguardException */
    public static function cleanUrl(string $url): string
    {
        try {
            return BaseUrl::origin($url, 'http://192.0.2.53:3000');
        } catch (\InvalidArgumentException $e) {
            throw new AdguardException($e->getMessage());
        }
    }
}
