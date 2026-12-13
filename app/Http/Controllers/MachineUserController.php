<?php

namespace App\Http\Controllers;

use App\Machine\MachineUserInput;
use App\Machine\UserSync;
use App\Models\MachineUser;
use App\Models\MachineUserHost;
use App\Models\MachineUserRemoval;
use App\Models\ScriptRun;
use App\Models\ScriptRunHost;
use App\Models\Server;
use App\Scripts\Runner;
use App\Scripts\ScriptException;
use App\Scripts\SshKey;
use App\Scripts\Targets;
use App\Scripts\Transport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Admin: the accounts and SSH keys LabMan keeps on your machines, and the preview/apply that puts them there. */
class MachineUserController extends Controller
{
    /** Who is where: every account LabMan knows or has seen, against every machine. */
    public function index()
    {
        $users = MachineUser::query()->with(['keys', 'targets', 'hosts'])->orderBy('username')->get();
        $servers = Server::query()->orderBy('name')->get();
        $scans = $servers->mapWithKeys(fn (Server $s) => [$s->id => UserSync::lastScan($s)]);

        // machine id => account name => what the scan saw
        $found = $scans->map(fn ($scan) => collect($scan['accounts'] ?? [])->keyBy('name'));
        $managed = $users->pluck('username')->all();

        return view('machine-users.index', [
            'users' => $users, 'servers' => $servers, 'scans' => $scans, 'found' => $found,
            'others' => $found->flatMap(fn ($accounts) => $accounts->keys())->unique()->diff($managed)->sort()->values(),
            'self' => $servers->mapWithKeys(fn (Server $s) => [$s->id => SshKey::runUser($s)]),
            'removals' => MachineUserRemoval::query()->where('state', 'pending')->get()->groupBy('server_id')->map(fn ($r) => $r->keyBy('username')),
            'states' => $servers->mapWithKeys(fn (Server $s) => [$s->id => UserSync::state($s)]),
            'hasKey' => SshKey::exists(),
            'last' => ScriptRun::query()->where('kind', 'users')->latest('id')->first(),
        ]);
    }

    /** Save the ticks of the who-is-where table (nothing changes on a machine until preview and apply). */
    public function assign(Request $request): RedirectResponse
    {
        $users = MachineUser::query()->with('targets')->whereKey(array_map('intval', (array) $request->input('users', [])))->get();
        $servers = Server::query()->whereKey(array_map('intval', (array) $request->input('machines', [])))->get();
        $cells = (array) $request->input('cells', []);
        $changed = 0;

        foreach ($users as $user) {
            foreach ($servers as $server) {
                $want = ! empty($cells[$user->id][$server->id]);
                if ($want !== UserSync::isAssigned($user, $server)) {
                    MachineUserInput::setOnServer($user, $server, $want);
                    $changed++;
                }
            }
        }

        return redirect()->route('machine-users.index')->with('status', $changed ? "Saved {$changed} change(s). Preview them to put them on the machines." : 'Nothing was changed.');
    }

    /** Take an account found on a machine into LabMan. */
    public function adopt(Request $request, Server $server): RedirectResponse
    {
        try {
            $user = MachineUserInput::adopt($server, (string) $request->input('username'));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['machine_users' => $e->getMessage()]);
        }
        MachineUserRemoval::query()->where('server_id', $server->id)->where('username', $user->username)->delete();

        return back()->with('status', "LabMan now manages {$user->username} on {$server->name}. It has ".$user->keys()->count().' key(s); check them and sudo under Edit.');
    }

    /** Stop managing an account: LabMan forgets it, and every machine stays exactly as it is. */
    public function forget(MachineUser $machineUser): RedirectResponse
    {
        $machineUser->delete();

        return redirect()->route('machine-users.index')->with('status', "LabMan no longer manages {$machineUser->username}. Nothing on any machine was changed.");
    }

    public function create()
    {
        return view('machine-users.form', ['user' => new MachineUser(['shell' => '/bin/bash', 'enabled' => true, 'sudo' => false]), 'targets' => Targets::choices(), 'shells' => UserSync::SHELLS, 'selected' => ['all' => false, 'groups' => [], 'servers' => []], 'keysText' => '']);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = MachineUserInput::save($this->input($request));

        return redirect()->route('machine-users.index')->with('status', "Saved {$user->username}. Preview the changes to put it on the machines.");
    }

    public function edit(MachineUser $machineUser)
    {
        $machineUser->load(['keys', 'targets']);

        return view('machine-users.form', [
            'user' => $machineUser, 'targets' => Targets::choices(), 'shells' => UserSync::SHELLS,
            'selected' => [
                'all' => $machineUser->targets->contains('kind', 'all'),
                'groups' => $machineUser->targets->where('kind', 'group')->pluck('value')->all(),
                'servers' => $machineUser->targets->where('kind', 'server')->pluck('value')->map(fn ($v) => (int) $v)->all(),
            ],
            'keysText' => $machineUser->keys->map->line()->implode("\n"),
        ]);
    }

    public function update(Request $request, MachineUser $machineUser): RedirectResponse
    {
        MachineUserInput::save($this->input($request), $machineUser);

        return redirect()->route('machine-users.index')->with('status', "Saved {$machineUser->username}. Preview the changes to update the machines.");
    }

    public function destroy(MachineUser $machineUser): RedirectResponse
    {
        if (! MachineUserInput::canDelete($machineUser)) {
            return redirect()->route('machine-users.index')->withErrors(['machine_users' => "{$machineUser->username} is still on machines. Disable it (or remove its machines), preview and apply so LabMan takes it back, then delete it."]);
        }
        $machineUser->delete();

        return redirect()->route('machine-users.index')->with('status', 'Deleted. Nothing on any machine was changed.');
    }

    /** One machine: the accounts it really has, what LabMan wants on it, and what is queued. */
    public function machine(Server $server)
    {
        $scan = UserSync::lastScan($server);
        $desired = UserSync::desiredFor($server);
        $known = MachineUser::query()->pluck('username')->all();
        $removals = MachineUserRemoval::query()->where('server_id', $server->id)->get()->keyBy('username');
        $self = SshKey::runUser($server);
        $deployed = MachineUserHost::query()->with('user')->where('server_id', $server->id)->where('state', 'active')->get()->map(fn ($h) => $h->user?->username)->filter()->all();

        $rows = [];
        $seen = [];
        foreach ($scan['accounts'] ?? [] as $a) {
            $seen[] = $a['name'];
            $a['managed'] = in_array($a['name'], $known, true);
            $a['wanted'] = $desired->contains('username', $a['name']);
            $a['deployed'] = in_array($a['name'], $deployed, true);
            $a['self'] = $a['name'] === $self;
            $a['removal'] = $removals[$a['name']] ?? null;
            $rows[] = $a;
        }
        $notThere = $desired->reject(fn (MachineUser $u) => in_array($u->username, $seen, true))->values();

        $spec = UserSync::specFor($server);
        $ready = null;
        if ($spec !== null) {
            $ready = ScriptRun::query()->where('kind', 'users')->where('dry_run', true)->whereIn('status', ['success', 'error'])->where('created_at', '>=', now()->subHours(2))
                ->whereHas('hosts', fn ($q) => $q->where('server_id', $server->id)->where('status', 'success')->where('spec_hash', $spec['hash']))->latest('id')->first();
        }

        return view('machine-users.machine', [
            'server' => $server, 'scan' => $scan, 'rows' => $rows, 'notThere' => $notThere, 'spec' => $spec, 'ready' => $ready,
            'hasKey' => SshKey::exists(), 'self' => $self,
            'last' => ScriptRunHost::query()->where('server_id', $server->id)->whereHas('run', fn ($q) => $q->where('kind', 'users'))->latest('id')->first(),
        ]);
    }

    /** Look at the accounts on one machine (changes nothing). The page script asks for JSON to show progress. */
    public function scan(Request $request, Server $server): RedirectResponse|JsonResponse
    {
        try {
            $result = UserSync::scan($server, app(Transport::class));
        } catch (ScriptException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->route('machine-users.machine', $server)->withErrors(['machine_users' => $e->getMessage()]);
        }

        return $request->expectsJson()
            ? response()->json(['accounts' => count($result['accounts'])])
            : redirect()->route('machine-users.machine', $server)->with('status', 'Looked at the accounts on '.$server->name.'.');
    }

    /** Queue accounts LabMan did not make to lose their keys, sudo rights and login on this machine. */
    public function queueRemovals(Request $request, Server $server): RedirectResponse
    {
        $request->validate(['accounts' => ['required', 'array'], 'accounts.*' => ['string', 'max:32']], ['accounts.required' => 'Tick the accounts to take access from.']);

        $queued = 0;
        foreach ((array) $request->input('accounts') as $name) {
            $queued += UserSync::queueRemoval($server, $name) ? 1 : 0;
        }

        if ($queued === 0) {
            return back()->withErrors(['machine_users' => 'Nothing was queued. Scan the machine first; LabMan will not touch system accounts, the account it logs in as, or users it manages (edit those instead).']);
        }

        return back()->with('status', "Queued {$queued} account(s). Preview the changes, then apply them.");
    }

    public function cancelRemoval(MachineUserRemoval $removal): RedirectResponse
    {
        $server = $removal->server_id;
        if ($removal->state === 'pending') {
            $removal->delete();
        }

        return back()->with('status', 'Left that account alone.');
    }

    /** Make a preview run: what would change on the machines (nothing is changed). */
    public function preview(Request $request): RedirectResponse
    {
        try {
            $servers = $request->boolean('everything') || ! $request->hasAny(['servers', 'groups'])
                ? Server::query()->orderBy('name')->get()
                : Targets::resolve((array) $request->input('servers', []), (array) $request->input('groups', []));
            $run = Runner::forUsers($servers, true, (string) $request->user()->name, 'ui', null, 'Preview of machine users');
        } catch (ScriptException $e) {
            return redirect()->route('machine-users.index')->withErrors(['machine_users' => $e->getMessage()]);
        }

        Runner::dispatch($run);

        return redirect()->route('runs.show', $run);
    }

    /** Apply what a preview showed. */
    public function apply(Request $request, ScriptRun $run): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm to apply the changes.']);

        try {
            $servers = Server::query()->whereIn('id', $run->hosts()->pluck('server_id'))
                ->when($request->filled('server'), fn ($q) => $q->whereKey((int) $request->input('server')))->orderBy('name')->get();
            $new = Runner::forUsers($servers, false, (string) $request->user()->name, 'ui', $run, 'Applied from preview #'.$run->id);
        } catch (ScriptException $e) {
            return redirect()->route('runs.show', $run)->withErrors(['scripts' => $e->getMessage()]);
        }

        Runner::dispatch($new);

        return redirect()->route('runs.show', $new)->with('status', 'Applying.');
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $in = $request->only(['username', 'full_name', 'shell', 'notes']);
        $in['sudo'] = $request->boolean('sudo');
        $in['enabled'] = $request->boolean('enabled');
        $in['keys'] = (string) $request->input('keys', '');
        $in['all'] = $request->boolean('all');
        $in['groups'] = (array) $request->input('groups', []);
        $in['servers'] = (array) $request->input('servers', []);

        return $in;
    }
}
