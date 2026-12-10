<?php

namespace App\Machine;

use App\Inventory\Slug;
use App\Models\MachineUser;
use App\Models\MachineUserHost;
use App\Models\Server;
use App\Scripts\Payload;
use App\Scripts\ScriptException;
use Illuminate\Support\Collection;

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
        $group = $server->group ? Slug::group($server->group) : null;

        return MachineUser::query()->with(['keys', 'targets'])->where('enabled', true)->orderBy('username')->get()
            ->filter(fn (MachineUser $u) => $u->targets->contains(fn ($t) => match ($t->kind) {
                'all' => true,
                'group' => $group !== null && Slug::group($t->value) === $group,
                'server' => (int) $t->value === $server->id,
                default => false,
            }))->values();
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

        if ($desired->isEmpty() && $retire->isEmpty()) {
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

        $text = implode("\n", $lines);

        return [
            'lines' => $text, 'hash' => hash('sha256', $text),
            'add' => $desired->pluck('username')->all(), 'retire' => $retire->map(fn ($h) => $h->user->username)->values()->all(),
        ];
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
        $self = $server->ssh_user ?: (string) \App\Support\Settings::get('ssh_user', '');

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
