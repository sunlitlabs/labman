<?php

namespace App\Scripts;

use App\Models\Server;
use App\Support\Settings;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs a command over the OpenSSH client with LabMan's key. Host keys are remembered on first contact (trust on
 * first use) in LabMan's own known-hosts file, and a changed key is refused, never accepted silently.
 */
final class SshTransport implements Transport
{
    public function run(Server $server, string $command, string $stdin, callable $onOutput, int $timeout): int
    {
        $host = (Settings::get('ssh_target') === 'domain' && $server->domain) ? $server->domain : $server->address;
        $user = $server->ssh_user ?: (string) Settings::get('ssh_user', '');
        $port = (int) $server->ssh_port ?: 22;

        if ($user === '') {
            throw new ScriptException("{$server->name} has no SSH user. Set one on the server, or a default under Settings.");
        }
        if (! preg_match('/^[A-Za-z0-9._@-]+$/', $user) || str_starts_with($user, '-') || ! preg_match('/^[A-Za-z0-9._:\[\]-]+$/', (string) $host) || str_starts_with((string) $host, '-')) {
            throw new ScriptException("{$server->name}: the SSH user or address contains characters LabMan will not pass to ssh.");
        }

        [$keyFile, $cleanup] = SshKey::temporaryFile();
        $knownHosts = storage_path('app/known_hosts');
        @mkdir(dirname($knownHosts), 0775, true);

        try {
            $process = new Process([
                'ssh', '-T', '-F', '/dev/null', '-i', $keyFile, '-l', $user, '-p', (string) $port,
                '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new',
                '-o', 'UserKnownHostsFile='.$knownHosts, '-o', 'ConnectTimeout=10', '-o', 'ServerAliveInterval=15',
                '-o', 'ServerAliveCountMax=4', '-o', 'LogLevel=ERROR', $host, $command,
            ], null, array_map(fn () => false, getenv()) + ['PATH' => getenv('PATH') ?: '/usr/bin:/bin', 'HOME' => sys_get_temp_dir()], $stdin, (float) $timeout);

            $process->start();
            $stopped = false;

            try {
                while ($process->isRunning()) {
                    $chunk = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
                    if ($chunk !== '' && $onOutput($chunk) === false && ! $stopped) {
                        $stopped = true;
                        $process->stop(3);
                    }
                    $process->checkTimeout();
                    usleep(100_000);
                }
            } catch (ProcessTimedOutException) {
                $process->stop(3);
                $onOutput("\n[LabMan] Stopped: this took longer than {$timeout} seconds.\n");

                return 124;
            }

            $tail = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
            if ($tail !== '') {
                $onOutput($tail);
            }

            return $stopped ? 130 : (int) $process->getExitCode();
        } finally {
            $cleanup();
        }
    }
}
