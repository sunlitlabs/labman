<?php

namespace App\Mcp\Tools;

use App\Machine\MachineUserInput;
use App\Machine\UserSync;
use App\Mcp\McpContext;
use App\Mcp\Tool;
use App\Mcp\ToolException;
use App\Models\MachineUser;
use App\Models\MachineUserRemoval;
use App\Scripts\Transport;
use App\Models\ScriptRun;
use App\Models\Server;
use App\Scripts\Params;
use App\Scripts\Runner;
use App\Scripts\ScriptException;
use App\Scripts\ScriptRepo;
use App\Scripts\SshKey;
use App\Scripts\Targets;
use Closure;

/**
 * Scripts and machine users for MCP clients: the scripts repository, running a script (with a confirmation the user
 * must have given), following a run, the history, LabMan's SSH key, and the accounts and keys kept on machines.
 */
final class ScriptTools
{
    /** @return list<Tool> */
    public static function all(): array
    {
        $target = [
            'servers' => ['type' => 'array', 'description' => 'Server names (or ids) to run on.', 'items' => ['type' => ['string', 'integer']]],
            'groups' => ['type' => 'array', 'description' => 'Server groups to run on (every server in the group).', 'items' => ['type' => 'string']],
        ];
        $wait = ['wait' => Tool::int('Seconds to wait for the run to finish before answering (0 to 60, default 20). A run that is still going is followed with scripts_run_status.')];

        $userFields = [
            'username' => Tool::str('Login name: lower-case letters, digits, _ and -.'),
            'full_name' => Tool::str('Full name (a comment on the account).'),
            'shell' => Tool::str('Login shell used when the account is created.', UserSync::SHELLS),
            'sudo' => Tool::bool('May use sudo without a password (default false).'),
            'enabled' => Tool::bool('Enabled (default true). Disabling takes the account back from the machines at the next apply.'),
            'notes' => Tool::str('Free text.'),
            'keys' => ['type' => 'array', 'description' => 'SSH public keys, one string each ("ssh-ed25519 AAAA… comment"). Replaces the saved keys.', 'items' => ['type' => 'string']],
            'all' => Tool::bool('Put the account on every machine, including ones added later.'),
            'groups' => ['type' => 'array', 'description' => 'Server groups the account lives on. Replaces the saved groups.', 'items' => ['type' => 'string']],
            'servers' => ['type' => 'array', 'description' => 'Servers (names or ids) the account lives on. Replaces the saved servers.', 'items' => ['type' => ['string', 'integer']]],
        ];

        return [
            new Tool('scripts_get_repository', 'Show the scripts repository', 'Where LabMan pulls its scripts from, which commit it is at, when it last pulled, and the last error. The access token is never shown.',
                [], [], 'admin', true, false, fn () => ['repository' => ScriptRepo::summary(), 'status' => ScriptRepo::status(), 'scripts' => count(ScriptRepo::catalog()['scripts'])]),

            new Tool('scripts_set_repository', 'Connect the scripts repository', 'Save the git repository LabMan pulls its scripts from (its scripts/ folder) and pull it now. LabMan checks it for new scripts whenever scripts are used. A token is only needed for a private repository; it passes through this conversation, so entering it in the LabMan UI avoids that. Anyone who can push to the branch can run code on the machines through LabMan.',
                ['url' => Tool::str('Repository address, e.g. https://github.com/your-org/labman-scripts'), 'branch' => Tool::str('Branch (default main).'), 'username' => Tool::str('Git user name for the token (default git).'), 'token' => Tool::str('Access token for a private repository (read access is enough). Omit to keep the saved one.'), 'credential' => Tool::str('Name of a vault credential to use instead of token.'), 'confirm' => Tool::bool('The user agreed to send a saved credential to a new address.')],
                ['url'], 'admin', false, false, fn (array $a) => self::guard(function () use ($a) {
                    ScriptRepo::save((string) $a['url'], (string) ($a['branch'] ?? 'main'), $a['username'] ?? null, $a['token'] ?? null,
                        filled($a['credential'] ?? null) ? VaultTools::pick((string) $a['credential'], (string) $a['url'], ($a['confirm'] ?? false) === true) : null);
                    $commit = ScriptRepo::pull();

                    return ['repository' => ScriptRepo::summary(), 'commit' => $commit, 'scripts' => count(ScriptRepo::catalog()['scripts'])];
                })),

            new Tool('scripts_remove_repository', 'Disconnect the scripts repository', 'LabMan stops pulling scripts. The run history is kept.',
                [], [], 'admin', false, true, function () {
                    ScriptRepo::forget();

                    return ['repository' => null];
                }),

            new Tool('scripts_pull', 'Pull the scripts repository now', 'Fetch the newest scripts right away (LabMan also checks whenever scripts are listed or run).',
                [], [], 'admin', false, false, fn () => self::guard(fn () => ['commit' => ScriptRepo::pull(), 'scripts' => count(ScriptRepo::catalog()['scripts'])])),

            new Tool('scripts_list', 'List the scripts', 'The scripts available to run, with what each does, whether it only reads, whether it has a dry run, whether it needs sudo, and the parameters it takes (name, type, default, required). Use this before scripts_run.',
                [], [], 'admin', true, false, function () {
                    ScriptRepo::refresh();
                    $catalog = ScriptRepo::catalog();

                    return ['commit' => $catalog['commit'], 'scripts' => array_values(array_map(fn ($s) => $s->summary(), $catalog['scripts'])), 'problems' => $catalog['problems']];
                }),

            new Tool('scripts_run', 'Run a script', 'RUNS A SCRIPT on real machines over SSH, one after the other, and records it in the history under the caller. Show the user the script, the machines, the values and the mode first, and only set confirm to true after they approved exactly that run. A dry run (when the script has one) changes nothing. Pass the commit from scripts_list so the run is refused if the repository moved on since the user looked.',
                ['script' => Tool::str('The script key from scripts_list.'), 'params' => ['type' => 'object', 'description' => 'Values for the script\'s parameters, as {NAME: value}. Missing ones take their default.', 'additionalProperties' => true]]
                    + $target + ['dry_run' => Tool::bool('Dry run: show what would change.'), 'note' => Tool::str('A note for the history (200 characters).'), 'commit' => Tool::str('The scripts repository commit the user reviewed.'), 'confirm' => Tool::bool('Must be true: the user approved this exact run.')] + $wait,
                ['script', 'confirm'], 'admin', false, true, fn (array $a, McpContext $ctx) => self::guard(function () use ($a, $ctx) {
                    if (($a['confirm'] ?? false) !== true) {
                        throw new ToolException('Not run: set confirm to true only after the user has approved exactly this run (script, machines, values and mode).');
                    }
                    ScriptRepo::refresh(true);
                    $script = ScriptRepo::find((string) $a['script']) ?? throw new ToolException("There is no script '{$a['script']}'. Use scripts_list.");
                    $values = Params::validate($script, (array) ($a['params'] ?? []));
                    $servers = Targets::resolve((array) ($a['servers'] ?? []), (array) ($a['groups'] ?? []));
                    $run = Runner::forScript($script, $values, $servers, (bool) ($a['dry_run'] ?? false), $ctx->label(), 'mcp', $a['commit'] ?? null, (string) ($a['note'] ?? ''), Targets::label($servers, (array) ($a['groups'] ?? [])));
                    Runner::dispatch($run);

                    return self::present(self::waitFor($run, (int) ($a['wait'] ?? 20)), 0);
                })),

            new Tool('scripts_run_status', 'Follow a run', 'The status of a run, each machine\'s result, and the output after the first `since` lines.',
                ['run_id' => Tool::int('The run id.'), 'since' => Tool::int('Skip this many output lines already seen.')] + $wait, ['run_id'], 'admin', true, false,
                function (array $a) {
                    $run = ScriptRun::find((int) $a['run_id']) ?? throw new ToolException('There is no run with that id. Use scripts_history.');

                    return self::present(self::waitFor($run, (int) ($a['wait'] ?? 0)), max(0, (int) ($a['since'] ?? 0)));
                }),

            new Tool('scripts_stop_run', 'Stop a run', 'Ask a run to stop: it ends after the machine it is on, or sooner if the connection lets it.',
                ['run_id' => Tool::int('The run id.')], ['run_id'], 'admin', false, true, function (array $a) {
                    $run = ScriptRun::find((int) $a['run_id']) ?? throw new ToolException('There is no run with that id.');
                    Runner::requestStop($run);

                    return self::present($run->fresh(), 0);
                }),

            new Tool('scripts_history', 'The run history', 'The audit trail: recent runs of scripts and machine users, newest first, with who ran them, where, with which values and the result. Output is left out; use scripts_run_status for a run\'s output.',
                ['limit' => Tool::int('How many (1 to 100, default 20).'), 'script' => Tool::str('Only this script key.'), 'status' => Tool::str('Only this result.', ['queued', 'running', 'success', 'error', 'stopped']), 'who' => Tool::str('Only runs by someone whose name contains this.'), 'host' => Tool::str('Only runs that touched a machine whose name contains this.')],
                [], 'admin', true, false, function (array $a) {
                    $q = ScriptRun::query()->latest('id')->limit(max(1, min(100, (int) ($a['limit'] ?? 20))));
                    foreach (['script' => 'script_key', 'status' => 'status'] as $arg => $col) {
                        if (filled($a[$arg] ?? null)) {
                            $q->where($col, $a[$arg]);
                        }
                    }
                    if (filled($a['who'] ?? null)) {
                        $q->where('actor', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $a['who']).'%');
                    }
                    if (filled($a['host'] ?? null)) {
                        $q->whereHas('hosts', fn ($h) => $h->where('host_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $a['host']).'%'));
                    }

                    return ['runs' => $q->get()->map(fn (ScriptRun $r) => self::summary($r))->values()];
                }),

            new Tool('ssh_key_get', 'Show LabMan\'s SSH public key', 'The public key LabMan logs in to machines with, and its fingerprint. Add it to the authorized_keys of the SSH user on each machine. The private key is never shown.',
                [], [], 'admin', true, false, fn () => ['exists' => SshKey::exists(), 'public_key' => SshKey::publicKey(), 'fingerprint' => SshKey::fingerprint()]),

            new Tool('ssh_key_generate', 'Make LabMan\'s SSH key', 'Make the key pair LabMan uses to reach machines. If one exists, replacing it locks LabMan out of every machine until it has the new public key, so it needs replace: true and the user\'s approval.',
                ['replace' => Tool::bool('Replace an existing key.')], [], 'admin', false, true, fn (array $a) => self::guard(function () use ($a) {
                    if (SshKey::exists() && ! ($a['replace'] ?? false)) {
                        throw new ToolException('LabMan already has a key. Replacing it locks it out of every machine until they have the new one: ask the user, then pass replace: true.');
                    }
                    SshKey::generate();

                    return ['public_key' => SshKey::publicKey(), 'fingerprint' => SshKey::fingerprint()];
                })),

            new Tool('ssh_check', 'Check SSH access to the servers', 'Logs in to the servers (all, or the ones named) with LabMan\'s key and reports, per server, whether it worked, which account it connected as, whether passwordless sudo works, and what is wrong when it did not. Changes nothing on the machines and records no run (a first contact does save the machine\'s host key).',
                ['servers' => ['type' => 'array', 'description' => 'Server names (or ids) to check. Default: all.', 'items' => ['type' => ['string', 'integer']]]], [], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $servers = filled($a['servers'] ?? null) ? Targets::resolve((array) $a['servers'], []) : Server::query()->orderBy('name')->get();
                    $checks = \App\Scripts\SshCheck::all($servers);

                    return ['reachable' => count(array_filter($checks, fn ($c) => $c['ok'])), 'total' => count($checks), 'servers' => $checks];
                })),

            // ---- machine users

            new Tool('machine_users_list', 'List machine users', 'The accounts LabMan keeps on machines: login name, sudo, keys (fingerprints), where each lives, and on which machines LabMan has put it.',
                [], [], 'admin', true, false, fn () => ['users' => MachineUser::query()->with(['keys', 'targets', 'hosts.server'])->orderBy('username')->get()->map(fn (MachineUser $u) => self::user($u))->values()]),

            new Tool('machine_user_create', 'Add a machine user', 'Add an account definition (nothing changes on any machine until machine_users_preview and machine_users_apply). Needs a login name; keys and where it lives can follow later.',
                $userFields, ['username'], 'admin', false, false, fn (array $a) => ['user' => self::user(MachineUserInput::save($a)), 'next' => 'machine_users_preview shows what would change on the machines.']),

            new Tool('machine_user_update', 'Change a machine user', 'Change a machine user (found by username); omitted fields keep their value. keys, groups and servers replace the saved lists. Nothing changes on a machine until preview and apply.',
                ['username' => Tool::str('The login name of the machine user to change.')] + array_diff_key($userFields, ['username' => 1]), ['username'], 'admin', false, false, function (array $a) {
                    $user = MachineUser::query()->where('username', (string) $a['username'])->first() ?? throw new ToolException("There is no machine user '{$a['username']}'. Use machine_users_list.");

                    return ['user' => self::user(MachineUserInput::save(array_diff_key($a, ['username' => 1]), $user))];
                }),

            new Tool('machine_user_delete', 'Delete a machine user', 'Delete a machine user definition. Refused while LabMan still has the account on a machine: disable it (enabled false), preview and apply first so it is taken back. Nothing on any machine changes by deleting.',
                ['username' => Tool::str('The login name.')], ['username'], 'admin', false, true, function (array $a) {
                    $user = MachineUser::query()->where('username', (string) $a['username'])->first() ?? throw new ToolException("There is no machine user '{$a['username']}'.");
                    if (! MachineUserInput::canDelete($user)) {
                        throw new ToolException("{$user->username} is still on machines. Disable it, run machine_users_preview and machine_users_apply so LabMan takes it back, then delete it.");
                    }
                    $user->delete();

                    return ['deleted' => $user->username];
                }),

            new Tool('machine_users_scan', 'Look at the accounts on machines', 'Connects to the machines (all, or the ones named) and lists the accounts people log in with there (uid 1000 and up): sudo, number of SSH keys, whether LabMan manages them. Changes nothing.',
                ['servers' => ['type' => 'array', 'description' => 'Server names (or ids). Default: all.', 'items' => ['type' => ['string', 'integer']]]], [], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $servers = filled($a['servers'] ?? null) ? Targets::resolve((array) $a['servers'], []) : Server::query()->orderBy('name')->get();
                    $managed = MachineUser::query()->pluck('username')->all();

                    return ['machines' => $servers->map(function (Server $s) use ($managed) {
                        try {
                            $scan = UserSync::scan($s, app(Transport::class));
                        } catch (ScriptException $e) {
                            return ['name' => $s->name, 'error' => $e->getMessage()];
                        }

                        return ['name' => $s->name, 'accounts' => array_map(fn ($x) => ['name' => $x['name'], 'sudo' => $x['sudo'] !== 'no', 'ssh_keys' => $x['keys'], 'disabled' => $x['locked'], 'managed' => in_array($x['name'], $managed, true)], $scan['accounts'])];
                    })->values()];
                })),

            new Tool('machine_user_adopt', 'Take an existing account into LabMan', 'Add an account found by machine_users_scan to LabMan, with the sudo right and public keys it has on that machine, assigned to that machine only. Nothing changes on the machine.',
                ['server' => Tool::str('The server the account was found on (name or id).'), 'username' => Tool::str('The login name.')], ['server', 'username'], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $server = Targets::resolve([$a['server']], [])->first();
                    try {
                        return ['user' => self::user(MachineUserInput::adopt($server, (string) $a['username']))];
                    } catch (\InvalidArgumentException $e) {
                        throw new ToolException($e->getMessage());
                    }
                })),

            new Tool('machine_user_forget', 'Stop managing a machine user', 'LabMan forgets the account. Every machine stays exactly as it is, including keys and sudo LabMan had put there. To take access back instead, disable the user and preview and apply.',
                ['username' => Tool::str('The login name.')], ['username'], 'admin', false, true, function (array $a) {
                    $user = MachineUser::query()->where('username', (string) $a['username'])->first() ?? throw new ToolException("There is no machine user '{$a['username']}'.");
                    $user->delete();

                    return ['forgotten' => $user->username];
                }),

            new Tool('machine_users_remove_access', 'Queue removing access from an unmanaged account', 'Queue an account LabMan does not manage (found by machine_users_scan) to lose its SSH keys, sudo and login on one machine. Nothing changes until preview and apply. Set cancel to true to take it out of the queue again.',
                ['server' => Tool::str('Server name or id.'), 'username' => Tool::str('The login name.'), 'cancel' => Tool::bool('Take it out of the queue instead.')], ['server', 'username'], 'admin', false, false,
                fn (array $a) => self::guard(function () use ($a) {
                    $server = Targets::resolve([$a['server']], [])->first();
                    $name = (string) $a['username'];
                    if ($a['cancel'] ?? false) {
                        MachineUserRemoval::query()->where('server_id', $server->id)->where('username', $name)->where('state', 'pending')->delete();

                        return ['queued' => false];
                    }
                    if (! UserSync::queueRemoval($server, $name)) {
                        throw new ToolException('Not queued: scan the machine first; system accounts, the account LabMan logs in as and users it manages are refused.');
                    }

                    return ['queued' => true, 'next' => 'machine_users_preview'];
                })),

            new Tool('machine_users_preview', 'Preview machine user changes', 'A DRY RUN over SSH: connects to the machines and reports what the machine users sync would create, change or take back there. Nothing is changed. Without servers or groups it covers every machine that has something to do. Show the output to the user, then machine_users_apply with the returned run id.',
                $target + $wait, [], 'admin', false, false, fn (array $a, McpContext $ctx) => self::guard(function () use ($a, $ctx) {
                    $servers = filled($a['servers'] ?? null) || filled($a['groups'] ?? null) ? Targets::resolve((array) ($a['servers'] ?? []), (array) ($a['groups'] ?? [])) : Server::query()->orderBy('name')->get();
                    $run = Runner::forUsers($servers, true, $ctx->label(), 'mcp', null, 'Preview of machine users');
                    Runner::dispatch($run);

                    return self::present(self::waitFor($run, (int) ($a['wait'] ?? 30)), 0) + ['next' => 'Show the user the output, then machine_users_apply with this run id once they approve.'];
                })),

            new Tool('machine_users_apply', 'Apply machine user changes', 'CHANGES MACHINES: creates and updates accounts, SSH keys and sudo rights exactly as a preview showed (from preview_run_id), and takes back what is no longer wanted (never deleting an account). Refused if the desired state changed since the preview, or the preview is older than two hours. Set confirm to true only after the user approved the preview.',
                ['preview_run_id' => Tool::int('The run id of a successful machine_users_preview.'), 'confirm' => Tool::bool('Must be true: the user approved the preview.')] + $wait, ['preview_run_id', 'confirm'], 'admin', false, true,
                fn (array $a, McpContext $ctx) => self::guard(function () use ($a, $ctx) {
                    if (($a['confirm'] ?? false) !== true) {
                        throw new ToolException('Not applied: set confirm to true only after the user approved the preview.');
                    }
                    $preview = ScriptRun::find((int) $a['preview_run_id']) ?? throw new ToolException('There is no run with that id.');
                    $servers = Server::query()->whereIn('id', $preview->hosts()->pluck('server_id'))->orderBy('name')->get();
                    $run = Runner::forUsers($servers, false, $ctx->label(), 'mcp', $preview, 'Applied from preview #'.$preview->id);
                    Runner::dispatch($run);

                    return self::present(self::waitFor($run, (int) ($a['wait'] ?? 30)), 0);
                })),
        ];
    }

    // ----------------------------------------------------------------------------- helpers

    /** Run a closure and turn a ScriptException into a tool error with the same message. */
    public static function guard(Closure $work): mixed
    {
        try {
            return $work();
        } catch (ScriptException $e) {
            throw new ToolException($e->getMessage());
        }
    }

    private static function waitFor(ScriptRun $run, int $seconds): ScriptRun
    {
        $until = microtime(true) + max(0, min(60, $seconds));
        while (! $run->fresh()->isFinished() && microtime(true) < $until) {
            usleep(500_000);
        }

        return $run->fresh();
    }

    /** @return array<string, mixed> */
    private static function summary(ScriptRun $r): array
    {
        return [
            'id' => $r->id, 'kind' => $r->kind, 'script' => $r->script_key, 'name' => $r->script_name, 'status' => $r->status, 'dry_run' => $r->dry_run,
            'machines' => $r->target_label, 'who' => $r->actor, 'via' => $r->source, 'params' => $r->params ?: new \stdClass, 'note' => $r->note, 'commit' => $r->script_commit,
            'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function present(ScriptRun $run, int $since): array
    {
        $lines = $run->combinedLines();

        return ['run' => self::summary($run), 'finished' => $run->isFinished(),
            'hosts' => $run->hosts()->get()->map(fn ($h) => ['name' => $h->host_name, 'status' => $h->status, 'exit_code' => $h->exit_code])->values(),
            'output' => implode("\n", array_slice($lines, $since)), 'total_lines' => count($lines),
            'next' => $run->isFinished() ? null : 'Still running: call scripts_run_status with this run_id (and since: '.count($lines).') to follow it.'];
    }

    /** @return array<string, mixed> */
    private static function user(MachineUser $u): array
    {
        $u->loadMissing(['keys', 'targets', 'hosts.server']);

        return [
            'username' => $u->username, 'full_name' => $u->full_name, 'shell' => $u->shell, 'sudo' => $u->sudo, 'enabled' => $u->enabled, 'notes' => $u->notes,
            'keys' => $u->keys->map(fn ($k) => ['type' => $k->key_type, 'label' => $k->label, 'fingerprint' => $k->fingerprint])->values(),
            'lives_on' => $u->targets->map(fn ($t) => $t->kind === 'all' ? ['all' => true] : [$t->kind => $t->value])->values(),
            'on_machines' => $u->hosts->where('state', 'active')->map(fn ($h) => $h->server?->name)->filter()->values(),
        ];
    }
}
