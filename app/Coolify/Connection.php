<?php

namespace App\Coolify;

use App\Models\Credential;
use App\Support\BaseUrl;
use App\Support\Secrets;
use App\Support\Vault;

/** The saved Coolify address, and the vault credentials holding its token and the GitHub token. */
final class Connection
{
    private const KEYS = ['coolify.url', 'coolify.token_credential', 'coolify.verify_tls', 'coolify.github_credential', 'coolify.interval'];

    public static function url(): ?string
    {
        return Secrets::plain('coolify.url');
    }

    public static function token(): ?string
    {
        return Vault::find(self::tokenId())?->secret;
    }

    public static function githubToken(): ?string
    {
        return Vault::find(self::githubId())?->secret;
    }

    public static function tokenId(): ?int
    {
        $id = Secrets::plain('coolify.token_credential');

        return $id === null ? null : (int) $id;
    }

    public static function githubId(): ?int
    {
        $id = Secrets::plain('coolify.github_credential');

        return $id === null ? null : (int) $id;
    }

    public static function verifyTls(): bool
    {
        return (Secrets::plain('coolify.verify_tls') ?? '1') === '1';
    }

    public static function exists(): bool
    {
        return self::url() !== null && self::token() !== null;
    }

    /** Seconds between checks of an app's branch. */
    public static function interval(): int
    {
        return max(5, (int) (Secrets::plain('coolify.interval') ?? 10));
    }

    /**
     * Save what was chosen or entered; a blank token keeps the saved one.
     *
     * @throws CoolifyException
     */
    public static function save(string $url, #[\SensitiveParameter] ?string $token, #[\SensitiveParameter] ?string $githubToken, bool $verifyTls, int $interval = 10, ?Credential $tokenCredential = null, ?Credential $githubCredential = null): void
    {
        try {
            $url = BaseUrl::origin($url, 'https://coolify.example.com');
        } catch (\InvalidArgumentException $e) {
            throw new CoolifyException($e->getMessage());
        }
        if ($tokenCredential === null && blank($token) && (self::token() === null || $url !== self::url())) {
            throw new CoolifyException('Enter the Coolify API token (a saved token is only reused for the same address).');
        }

        Secrets::putPlain('coolify.url', $url);
        Secrets::putPlain('coolify.verify_tls', $verifyTls ? '1' : '0');
        Secrets::putPlain('coolify.interval', (string) max(5, min(3600, $interval)));
        if ($tokenCredential === null && filled($token)) {
            $tokenCredential = Vault::keep(self::tokenId(), 'Coolify API token', null, trim($token));
        }
        if ($githubCredential === null && filled($githubToken)) {
            $githubCredential = Vault::keep(self::githubId(), 'GitHub token', null, trim($githubToken));
        }
        if ($tokenCredential !== null) {
            Secrets::putPlain('coolify.token_credential', (string) $tokenCredential->id);
        }
        if ($githubCredential !== null) {
            Secrets::putPlain('coolify.github_credential', (string) $githubCredential->id);
            Vault::used($githubCredential, 'https://api.github.com');
        }
        if ($inUse = Vault::find(self::tokenId())) {
            Vault::used($inUse, $url);
        }
    }

    public static function forget(): void
    {
        Secrets::forget(self::KEYS);
    }
}
