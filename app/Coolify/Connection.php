<?php

namespace App\Coolify;

use App\Support\BaseUrl;
use App\Support\Secrets;

/** The saved Coolify address and token, and the GitHub token. Tokens are encrypted and never shown again. */
final class Connection
{
    private const KEYS = ['coolify.url', 'coolify.token', 'coolify.verify_tls', 'coolify.github_token', 'coolify.interval'];

    public static function url(): ?string
    {
        return Secrets::plain('coolify.url');
    }

    public static function token(): ?string
    {
        return Secrets::get('coolify.token');
    }

    public static function githubToken(): ?string
    {
        return Secrets::get('coolify.github_token');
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
     * Save what was entered; a blank token keeps the saved one.
     *
     * @throws CoolifyException
     */
    public static function save(string $url, #[\SensitiveParameter] ?string $token, #[\SensitiveParameter] ?string $githubToken, bool $verifyTls, int $interval = 10): void
    {
        try {
            $url = BaseUrl::origin($url, 'https://coolify.example.com');
        } catch (\InvalidArgumentException $e) {
            throw new CoolifyException($e->getMessage());
        }
        if (blank($token) && (self::token() === null || $url !== self::url())) {
            throw new CoolifyException('Enter the Coolify API token (a saved token is only reused for the same address).');
        }

        Secrets::putPlain('coolify.url', $url);
        Secrets::putPlain('coolify.verify_tls', $verifyTls ? '1' : '0');
        Secrets::putPlain('coolify.interval', (string) max(5, min(3600, $interval)));
        if (filled($token)) {
            Secrets::put('coolify.token', trim($token));
        }
        if (filled($githubToken)) {
            Secrets::put('coolify.github_token', trim($githubToken));
        }
    }

    public static function forget(): void
    {
        Secrets::forget(self::KEYS);
    }
}
