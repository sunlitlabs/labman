<?php

namespace App\Scripts;

use App\Models\Server;
use Illuminate\Support\Collection;

/**
 * Can LabMan log in to a machine over SSH? Connects, prints who it is and whether passwordless sudo works, and
 * explains in plain words what went wrong when it cannot. Changes nothing on the machine and records no run.
 */
final class SshCheck
{
    private const COMMAND = 'printf "LABMAN_SSH_OK %s\n" "$(id -un)"; if sudo -n true 2>/dev/null; then echo LABMAN_SUDO_YES; else echo LABMAN_SUDO_NO; fi';

    /**
     * @param  Collection<int, Server>|null  $servers  default: every server
     * @return list<array{server: string, id: int, ok: bool, user: ?string, sudo: ?bool, message: string}>
     */
    public static function all(?Collection $servers = null): array
    {
        $servers ??= Server::query()->orderBy('name')->get();

        return $servers->map(fn (Server $s) => self::one($s))->values()->all();
    }

    /** @return array{server: string, id: int, ok: bool, user: ?string, sudo: ?bool, message: string} */
    public static function one(Server $server): array
    {
        $result = ['server' => $server->name, 'id' => $server->id, 'ok' => false, 'user' => null, 'sudo' => null, 'message' => ''];

        if (! SshKey::exists()) {
            return ['message' => 'LabMan has no SSH key yet. Make one on the Scripts page first.'] + $result;
        }

        $out = '';
        try {
            $exit = app(Transport::class)->run($server, self::COMMAND, '', function (string $chunk) use (&$out) {
                $out .= $chunk;

                return true;
            }, 20);
        } catch (ScriptException $e) {
            return ['message' => $e->getMessage()] + $result;
        } catch (\Throwable $e) {
            // Anything unexpected (ssh missing from the image, a temp directory that cannot be written...) is shown, not a 500.
            report($e);

            return ['message' => 'LabMan could not start ssh: '.class_basename($e).': '.$e->getMessage()] + $result;
        }

        if ($exit === 0 && preg_match('/^LABMAN_SSH_OK (\S+)$/m', $out, $m)) {
            $sudo = str_contains($out, 'LABMAN_SUDO_YES');

            return ['ok' => true, 'user' => $m[1], 'sudo' => $sudo, 'message' => "Logged in as {$m[1]}; ".($sudo ? 'sudo works without a password.' : 'no passwordless sudo (scripts that need sudo will fail).')] + $result;
        }

        return ['message' => self::explain($out, $exit, $server)] + $result;
    }

    private static function explain(string $out, int $exit, Server $server): string
    {
        $line = trim(strtok(trim($out), "\n") ?: '');

        return match (true) {
            str_contains($out, 'REMOTE HOST IDENTIFICATION HAS CHANGED'), str_contains($out, 'Host key verification failed') => 'The host key changed since LabMan first saw this machine, so LabMan refuses to connect. If you reinstalled it, remove its line from storage/app/known_hosts.',
            str_contains($out, 'Permission denied') => 'The machine refused LabMan\'s key. Add the public key from the Scripts page to authorized_keys of '.(SshKey::runUser($server) ?: 'the run user').' there.',
            $exit === 124 => 'No answer within 20 seconds.',
            str_contains($out, 'timed out'), str_contains($out, 'No route to host'), str_contains($out, 'refused'), str_contains($out, 'Could not resolve'), str_contains($out, 'unreachable') => 'Cannot reach it: '.$line,
            default => 'Failed (exit '.$exit.')'.($line !== '' ? ': '.$line : '.'),
        };
    }
}
