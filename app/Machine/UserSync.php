<?php

namespace App\Machine;

use App\Models\MachineUser;
use App\Models\MachineUserHost;
use App\Models\MachineUserRemoval;
use App\Models\ScriptRunHost;
use App\Models\Server;
use App\Scripts\Payload;
use App\Scripts\ScriptException;
use App\Scripts\SshKey;
use App\Scripts\Transport;
use App\Support\Slug;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Machine users: the accounts, SSH keys and sudo rights LabMan keeps on your machines. Not a script: LabMan builds
 * the desired state for each machine itself, sends it with a fixed, reviewed shell script (resources/remote/users.sh)
 * and records what it did, so it can take back exactly what it gave and nothing else.
 *
 * Accounts are never deleted. Taking one back removes its keys and sudo rights, and disables the account if LabMan
 * created it.
 */
final class UserSync
{
    /** Login shells a machine user may be given. */
    public const SHELLS = ['/bin/bash', '/bin/sh', '/bin/zsh', '/usr/bin/zsh', '/usr/bin/fish', '/bin/dash'];

    /** The users that belong on a machine. @return Collection<int, MachineUser> */
    public static function desiredFor(Server $server): Collection
    {
        return MachineUser::query()->with(['keys', 'targets'])->where('enabled', true)->orderBy('username')->get()
            ->filter(fn (MachineUser $u) => self::isAssigned($u, $server))->values();
    }

    /** Is this account meant to be on this machine (whether or not it is switched on)? A machine exception wins. */
    public static function isAssigned(MachineUser $user, Server $server): bool
    {
        if ($user->targets->contains(fn ($t) => $t->kind === 'except' && (int) $t->value === $server->id)) {
            return false;
        }
        $group = $server->group ? Slug::group($server->group) : null;

        return $user->targets->contains(fn ($t) => match ($t->kind) {
            'all' => true,
            'group' => $group !== null && Slug::group($t->value) === $group,
            'server' => (int) $t->value === $server->id,
            default => false,
        });
    }

    /**
     * What a machine should look like, as the lines the remote script reads, plus a hash that changes when any of it does.
     *
     * @return array{lines: string, hash: string, add: list<string>, retire: list<string>}|null null when there is nothing for this machine
     */
    public static function specFor(Server $server): ?array
    {
        $desired = self::desiredFor($server);
        $desiredIds = $desired->pluck('id')->all();

        $retire = MachineUserHost::query()->with('user')->where('server_id', $server->id)->where('state', 'active')->whereNotIn('machine_user_id', $desiredIds ?: [0])->get()
            ->filter(fn (MachineUserHost $h) => $h->user !== null);

        $removals = MachineUserRemoval::query()->where('server_id', $server->id)->where('state', 'pending')->orderBy('username')->get();

        if ($desired->isEmpty() && $retire->isEmpty() && $removals->isEmpty()) {
            return null;
        }

        // An account LabMan made and disabled earlier, wanted again: it has to be switched back on.
        $disabled = MachineUserHost::query()->where('server_id', $server->id)->where('state', 'retired')->where('created_by_labman', true)->pluck('machine_user_id')->all();

        $lines = [];
        foreach ($desired as $u) {
            $full = trim((string) preg_replace('/[^A-Za-z0-9 ._-]/', '', (string) $u->full_name));
            $lines[] = implode("\t", ['U', $u->username, $u->sudo ? '1' : '0', in_array($u->shell, self::SHELLS, true) ? $u->shell : '/bin/bash', in_array($u->id, $disabled, true) ? '1' : '0', $full !== '' ? $full : '-']);
            foreach ($u->keys as $k) {
                $lines[] = implode("\t", ['K', $u->username, $k->line()]);
            }
        }
        foreach ($retire as $h) {
            $lines[] = implode("\t", ['R', $h->user->username, $h->created_by_labman ? '1' : '0']);
        }

        foreach ($removals as $r) {
            $lines[] = implode("\t", ['X', $r->username]);
        }

        $text = implode("\n", $lines);

        return [
            'lines' => $text, 'hash' => hash('sha256', $text),
            'add' => $desired->pluck('username')->all(), 'retire' => $retire->map(fn ($h) => $h->user->username)->values()->all(),
            'remove' => $removals->pluck('username')->all(),
        ];
    }

    /**
     * Is this machine up to date with what LabMan wants on it?
     *
     * @return array{state: 'none'|'current'|'pending'|'failed', at: ?\Illuminate\Support\Carbon}  failed = the last attempt could not finish (for example the machine is off)
     */
    public static function state(Server $server): array
    {
        $spec = self::specFor($server);
        if ($spec === null) {
            return ['state' => 'none', 'at' => null];
        }

        $applied = MachineUserHost::query()->where('server_id', $server->id)->where('state', 'active')->pluck('applied_hash', 'machine_user_id');
        $inSync = $spec['retire'] === [] && $spec['remove'] === []
            && self::desiredFor($server)->every(fn (MachineUser $u) => ($applied[$u->id] ?? null) === $spec['hash']);
        if ($inSync) {
            return ['state' => 'current', 'at' => null];
        }

        $last = ScriptRunHost::query()->where('server_id', $server->id)->whereHas('run', fn ($q) => $q->where('kind', 'users'))->latest('id')->first();
        if ($last !== null && $last->status === 'error') {
            return ['state' => 'failed', 'at' => $last->finished_at ?? $last->updated_at];
        }

        return ['state' => 'pending', 'at' => null];
    }

    /** Queue an unmanaged account, seen in the last scan, to lose its access here. False when it must not be. */
    public static function queueRemoval(Server $server, string $name): bool
    {
        $a = collect(self::lastScan($server)['accounts'] ?? [])->firstWhere('name', $name);
        if ($a === null || $a['uid'] < 1000 || $name === SshKey::runUser($server) || MachineUser::query()->where('username', $name)->exists()) {
            return false;
        }
        MachineUserRemoval::query()->updateOrCreate(['server_id' => $server->id, 'username' => $name], ['state' => 'pending', 'done_at' => null]);

        return true;
    }

    /**
     * Look at the accounts on a machine (changes nothing) and remember what was found. A failure is remembered too, so
     * the pages can say why, next to whatever an earlier look found.
     *
     * @return array{at: int, accounts: list<array<string, mixed>>, error: ?string}
     *
     * @throws ScriptException
     */
    public static function scan(Server $server, Transport $transport): array
    {
        try {
            $result = self::look($server, $transport);
        } catch (ScriptException $e) {
            $before = self::lastScan($server);
            Cache::forever(self::scanKey($server), ['at' => $before['at'] ?? time(), 'accounts' => $before['accounts'] ?? [], 'error' => $e->getMessage()]);

            throw $e;
        }
        Cache::forever(self::scanKey($server), $result);

        return $result;
    }

    /** @return array{at: int, accounts: list<array<string, mixed>>, error: null} */
    private static function look(Server $server, Transport $transport): array
    {
        $self = SshKey::runUser($server);
        $payload = Payload::build(['shell' => 'sh', 'sudo' => true], self::body(''), ['USERS_MODE' => 'scan', 'SELF_USER' => $self],
            ['run_id' => 0, 'host' => $server->name, 'script' => 'machine-users-scan', 'dry_run' => true]);

        $out = '';
        $exit = $transport->run($server, $payload['command'], $payload['stdin'], function (string $chunk) use (&$out): bool {
            $out .= $chunk;

            return strlen($out) < 500_000;
        }, 60);

        if ($exit !== 0 || ! str_contains($out, 'SCAN-DONE')) {
            $why = trim((string) preg_replace('/\s+/', ' ', mb_substr($out, -300)));
            throw new ScriptException("Could not look at the accounts on {$server->name} (exit {$exit})".($why !== '' ? ': '.$why : '.'));
        }

        $accounts = [];
        $keys = [];
        foreach (explode("\n", $out) as $line) {
            $f = explode("\t", rtrim($line, "\r"));
            if (($f[0] ?? '') === 'KEY' && count($f) >= 3) {
                $keys[$f[1]][] = implode(' ', array_slice($f, 2));
            } elseif (($f[0] ?? '') === 'ACCOUNT' && count($f) >= 8) {
                $accounts[] = ['name' => $f[1], 'uid' => (int) $f[2], 'shell' => $f[3], 'sudo' => $f[4], 'keys' => (int) $f[5], 'mine' => (int) $f[6], 'locked' => $f[7] === 'yes'];
            }
        }
        $accounts = array_map(fn ($a) => $a + ['key_lines' => $keys[$a['name']] ?? []], $accounts);
        usort($accounts, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return ['at' => time(), 'accounts' => $accounts, 'error' => null];
    }

    /** @return ?array{at: int, accounts: list<array<string, mixed>>, error: ?string} */
    public static function lastScan(Server $server): ?array
    {
        return Cache::get(self::scanKey($server));
    }

    private static function scanKey(Server $server): string
    {
        return 'machine-users-scan:'.$server->id;
    }

    /**
     * The script text for one machine (the fixed script with this machine's desired state in front of it).
     *
     * @throws ScriptException
     */
    public static function body(string $spec): string
    {
        $script = (string) file_get_contents(resource_path('remote/users.sh'));
        if ($script === '') {
            throw new ScriptException('The machine users script is missing from this installation.');
        }
        do {
            $token = 'LABMAN_SPEC_'.bin2hex(random_bytes(6));
        } while (str_contains($spec, $token));

        return "SPEC=\$(cat <<'{$token}'\n{$spec}\n{$token}\n)\n".$script;
    }

    /** @return array{command: string, stdin: string} */
    public static function payload(Server $server, string $spec, bool $dryRun, int $runId): array
    {
        $self = \App\Scripts\SshKey::runUser($server);

        return Payload::build(['shell' => 'sh', 'sudo' => true], self::body($spec), ['USERS_MODE' => $dryRun ? 'plan' : 'apply', 'SELF_USER' => $self],
            ['run_id' => $runId, 'host' => $server->name, 'script' => 'machine-users', 'dry_run' => $dryRun]);
    }

    /**
     * Remember what a real run did on a machine: which accounts LabMan made, which it now has, which it took back.
     * Accounts are recorded only from what the machine reported, never from what was merely asked.
     */
    public static function recordApplied(Server $server, string $spec, string $hash, string $output, bool $success): void
    {
        $created = [];
        if (preg_match_all('/^\+ create account (\S+)/m', $output, $m)) {
            $created = $m[1];
        }
        $ids = MachineUser::query()->pluck('id', 'username');

        foreach ($spec === '' ? [] : explode("\n", $spec) as $line) {
            $f = explode("\t", $line);
            $name = $f[1] ?? '';

            if (($f[0] ?? '') === 'X') {
                // An account that was not LabMan's: done only when the machine said it disabled it.
                if (str_contains($output, "+ disable account {$name} ") || str_contains($output, "note: {$name} is already gone")) {
                    MachineUserRemoval::query()->where('server_id', $server->id)->where('username', $name)->update(['state' => 'done', 'done_at' => now()]);
                }

                continue;
            }

            $user = $ids[$name] ?? null;
            if ($user === null) {
                continue;
            }

            if (($f[0] ?? '') === 'U') {
                $failed = str_contains($output, "! refusing to manage {$name}");
                if ($failed || (! $success && ! in_array($name, $created, true))) {
                    continue;
                }
                $row = MachineUserHost::query()->firstOrNew(['machine_user_id' => $user, 'server_id' => $server->id]);
                $row->fill([
                    'created_by_labman' => $row->created_by_labman || in_array($name, $created, true),
                    'state' => 'active', 'applied_hash' => $success ? $hash : $row->applied_hash, 'applied_at' => now(),
                ])->save();
            } elseif (($f[0] ?? '') === 'R' && $success && ! str_contains($output, "! refusing to retire {$name}")) {
                MachineUserHost::query()->where('machine_user_id', $user)->where('server_id', $server->id)->update(['state' => 'retired', 'applied_at' => now()]);
            }
        }
    }
}
