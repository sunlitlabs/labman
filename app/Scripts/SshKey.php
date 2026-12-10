<?php

namespace App\Scripts;

use App\Support\Secrets;
use Symfony\Component\Process\Process;

/**
 * LabMan's own SSH identity: a key pair it generates. The private half is stored encrypted and is only ever written to
 * a temporary file (mode 0600) for the length of one connection. The public half is what you put on your machines.
 */
final class SshKey
{
    private const PRIVATE = 'scripts.ssh_private';

    private const PUBLIC = 'scripts.ssh_public';

    public static function exists(): bool
    {
        return Secrets::plain(self::PUBLIC) !== null && Secrets::get(self::PRIVATE) !== null;
    }

    public static function publicKey(): ?string
    {
        return self::exists() ? Secrets::plain(self::PUBLIC) : null;
    }

    public static function fingerprint(): ?string
    {
        $pub = self::publicKey();

        return $pub ? \App\Machine\PublicKey::fingerprintOf($pub) : null;
    }

    /** Make the key pair if there is none. @throws ScriptException */
    public static function ensure(): string
    {
        return self::publicKey() ?? self::generate();
    }

    /**
     * Make a new key pair, replacing any old one. Machines have to be given the new public key before they accept LabMan again.
     *
     * @throws ScriptException
     */
    public static function generate(): string
    {
        $dir = sys_get_temp_dir().'/labman-key-'.bin2hex(random_bytes(6));
        if (! @mkdir($dir, 0700, true)) {
            throw new ScriptException('Cannot create a temporary directory for the key.');
        }

        try {
            $p = new Process(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', 'labman', '-f', $dir.'/k'], null, ['PATH' => getenv('PATH') ?: '/usr/bin:/bin'], null, 30);
            $p->run();
            if (! $p->isSuccessful() || ! is_file($dir.'/k') || ! is_file($dir.'/k.pub')) {
                throw new ScriptException('Could not generate a key: ssh-keygen is not available or failed.');
            }
            $private = (string) file_get_contents($dir.'/k');
            $public = trim((string) file_get_contents($dir.'/k.pub'));
        } finally {
            @unlink($dir.'/k');
            @unlink($dir.'/k.pub');
            @rmdir($dir);
        }

        Secrets::put(self::PRIVATE, $private);
        Secrets::putPlain(self::PUBLIC, $public);

        return $public;
    }

    /**
     * The private key in a file only this process can read. Call the returned closure to delete it.
     *
     * @return array{0: string, 1: \Closure(): void}
     *
     * @throws ScriptException
     */
    public static function temporaryFile(): array
    {
        $private = Secrets::get(self::PRIVATE) ?? throw new ScriptException('LabMan has no SSH key yet. Make one on the Scripts page.');
        $path = tempnam(sys_get_temp_dir(), 'lmk');
        if ($path === false) {
            throw new ScriptException('Cannot write a temporary key file.');
        }
        chmod($path, 0600);
        file_put_contents($path, rtrim($private)."\n");

        return [$path, function () use ($path) { @unlink($path); }];
    }

    /** The account LabMan logs in as to run things on a machine: its run user, else the default run user. Never the Copy SSH user. */
    public static function runUser(\App\Models\Server $server): string
    {
        return (string) ($server->run_user ?: \App\Support\Settings::get('run_user', ''));
    }

    public static function forget(): void
    {
        Secrets::forget([self::PRIVATE, self::PUBLIC]);
    }
}
