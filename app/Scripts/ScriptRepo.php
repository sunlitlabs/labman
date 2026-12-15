<?php

namespace App\Scripts;

use App\Git\GitRepo;
use App\Git\GitException;
use App\Git\RepoConfig;
use App\Models\Credential;
use App\Support\Secrets;
use App\Support\Vault;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The git repository the scripts come from. LabMan checks it whenever scripts are used (see refresh(), plus the
 * "Pull now" button), keeps a disposable working copy, and reads the scripts out of `scripts/<key>/`. It never
 * writes to the repository. A token is only needed for a private repository, and is a vault credential.
 */
final class ScriptRepo
{
    private const PLAIN = ['url' => 'scripts.url', 'branch' => 'scripts.branch', 'username' => 'scripts.username'];

    private const CREDENTIAL = 'scripts.credential';

    /** @var array<string, mixed>|null */
    private static ?array $loaded = null;

    /** @return array{url: string, branch: string, username: string, token: string, author_name: string, author_email: string}|null */
    public static function config(): ?array
    {
        $url = Secrets::plain(self::PLAIN['url']) ?: (string) config('labman.scripts.url');
        if ($url === '') {
            return null;
        }

        $login = Vault::find(self::credentialId());

        return [
            'url' => $url,
            'branch' => Secrets::plain(self::PLAIN['branch']) ?: 'main',
            'username' => $login?->username ?: (Secrets::plain(self::PLAIN['username']) ?: 'git'),
            'token' => (string) $login?->secret,
            'author_name' => 'LabMan', 'author_email' => 'labman@localhost',
        ];
    }

    public static function credentialId(): ?int
    {
        $id = Secrets::plain(self::CREDENTIAL);

        return $id === null ? null : (int) $id;
    }

    public static function configured(): bool
    {
        return self::config() !== null;
    }

    /** What is safe to show: everything but the token. @return array{url: string, branch: string, username: string, has_token: bool}|null */
    public static function summary(): ?array
    {
        $c = self::config();

        return $c ? ['url' => $c['url'], 'branch' => $c['branch'], 'username' => $c['username'], 'has_token' => $c['token'] !== ''] : null;
    }

    /**
     * Save the connection (the credential is kept when none is given; false removes it) and clear the old working copy.
     *
     * @throws ScriptException
     */
    public static function save(string $url, string $branch, ?string $username, ?string $token, Credential|false|null $credential = null): void
    {
        try {
            $url = RepoConfig::cleanUrl($url);
            $branch = RepoConfig::cleanBranch($branch !== '' ? $branch : 'main');
        } catch (\InvalidArgumentException $e) {
            throw new ScriptException($e->getMessage());
        }

        Secrets::putPlain(self::PLAIN['url'], $url);
        Secrets::putPlain(self::PLAIN['branch'], $branch);
        Secrets::putPlain(self::PLAIN['username'], filled($username) ? trim((string) $username) : 'git');
        if ($credential === null && filled($token)) {
            $name = filled($username) && trim((string) $username) !== 'git' ? trim((string) $username) : null;
            $credential = Vault::keep(self::credentialId(), 'Scripts repository token', $name, (string) $token);
        }
        if ($credential === false) {
            Secrets::forget([self::CREDENTIAL]);
        } elseif ($credential !== null) {
            Secrets::putPlain(self::CREDENTIAL, (string) $credential->id);
            Vault::used($credential, $url);
        }
        self::forgetStatus();
        self::$loaded = null;
    }

    public static function forget(): void
    {
        Secrets::forget([...array_values(self::PLAIN), self::CREDENTIAL]);
        self::forgetStatus();
        self::$loaded = null;
    }

    public static function repo(?array $config = null): GitRepo
    {
        $config ??= self::config() ?? throw new ScriptException('The scripts repository is not set up yet.');

        return new GitRepo($config, storage_path('app/scripts-repo'));
    }

    /**
     * Fetch the branch tip into the working copy and remember when and what.
     *
     * @return string the commit now checked out
     *
     * @throws ScriptException
     */
    public static function pull(): string
    {
        Secrets::putPlain('scripts.attempted_at', now()->toIso8601String());
        self::$loaded = null;

        try {
            $commit = self::repo()->sync();
        } catch (GitException $e) {
            Secrets::putPlain('scripts.error', $e->getMessage());

            throw new ScriptException($e->getMessage());
        }

        Secrets::putPlain('scripts.commit', $commit);
        Secrets::putPlain('scripts.pulled_at', now()->toIso8601String());
        Secrets::forget(['scripts.error']);

        return $commit;
    }

    /**
     * Check for new scripts before doing something with them. Browsing pages pull at most every few seconds; anything that
     * is about to run something passes $force so it works from the newest commit. Never throws: a failure (say the git host is
     * down) is shown on the Scripts page and the last pulled copy is used.
     */
    public static function refresh(bool $force = false): void
    {
        if (! self::configured()) {
            return;
        }
        $last = Secrets::plain('scripts.attempted_at');
        if (! $force && $last !== null && now()->diffInSeconds(\Illuminate\Support\Carbon::parse($last), true) < (int) config('labman.scripts.refresh_after', 10)) {
            return;
        }

        try {
            self::pull();
        } catch (ScriptException) {
            // remembered in scripts.error
        }
    }

    /** @return array{commit: ?string, pulled_at: ?string, attempted_at: ?string, error: ?string} */
    public static function status(): array
    {
        return [
            'commit' => Secrets::plain('scripts.commit'), 'pulled_at' => Secrets::plain('scripts.pulled_at'),
            'attempted_at' => Secrets::plain('scripts.attempted_at'), 'error' => Secrets::plain('scripts.error'),
        ];
    }

    /** The commit of the working copy, or null before the first pull. */
    public static function head(): ?string
    {
        if (! self::configured() || ! is_dir(storage_path('app/scripts-repo/.git'))) {
            return null;
        }

        try {
            return self::repo()->head();
        } catch (\Throwable) {
            return null;
        }
    }

    // ----------------------------------------------------------------------------- the catalog

    /**
     * The scripts in the working copy, and the ones that could not be read (key => why).
     *
     * @return array{scripts: array<string, Script>, problems: array<string, string>, commit: ?string}
     */
    public static function catalog(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        $out = ['scripts' => [], 'problems' => [], 'commit' => null];
        $head = self::head();
        if ($head === null) {
            return self::$loaded = $out;
        }
        $out['commit'] = $head;
        $repo = self::repo();

        $keys = [];
        foreach ($repo->tracked() as $path) {
            if (preg_match('#^scripts/([^/]+)/script\.yml$#', $path, $m)) {
                $keys[] = $m[1];
            }
        }
        sort($keys);

        foreach ($keys as $key) {
            try {
                $manifest = Yaml::parse((string) $repo->read("scripts/{$key}/script.yml"));
                if (! is_array($manifest)) {
                    throw new ScriptException('script.yml is not a mapping');
                }
                $body = $repo->read("scripts/{$key}/run.sh") ?? throw new ScriptException('run.sh is missing');
                $out['scripts'][$key] = Script::fromManifest($key, $manifest, $body);
            } catch (ParseException $e) {
                $out['problems'][$key] = 'script.yml is not valid YAML: '.$e->getMessage();
            } catch (ScriptException|GitException $e) {
                $out['problems'][$key] = $e->getMessage();
            }
        }

        return self::$loaded = $out;
    }

    public static function find(string $key): ?Script
    {
        return self::catalog()['scripts'][$key] ?? null;
    }

    public static function flush(): void
    {
        self::$loaded = null;
    }

    private static function forgetStatus(): void
    {
        Secrets::forget(['scripts.commit', 'scripts.pulled_at', 'scripts.attempted_at', 'scripts.error']);
    }
}
