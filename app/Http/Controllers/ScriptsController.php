<?php

namespace App\Http\Controllers;

use App\Git\RepoUrl;
use App\Models\ScriptRun;
use App\Scripts\ScriptException;
use App\Scripts\ScriptRepo;
use App\Scripts\SshKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Admin: where the scripts come from, LabMan's SSH key, and the list of scripts you can run. */
class ScriptsController extends Controller
{
    public function index(Request $request)
    {
        ScriptRepo::refresh();
        $catalog = ScriptRepo::catalog();

        // Servers ticked on the server list: carried to the run form so they are already ticked there.
        $carry = ['servers' => array_values(array_filter(array_map('strval', (array) $request->query('servers', [])))), 'groups' => array_values(array_filter(array_map('strval', (array) $request->query('groups', []))))];
        $carryLabels = [
            ...\App\Models\Server::query()->whereIn('id', array_map('intval', $carry['servers']))->orderBy('name')->pluck('name')->all(),
            ...array_map(fn ($g) => 'group '.$g, $carry['groups']),
        ];

        return view('scripts.index', [
            'carry' => array_filter($carry), 'carryLabels' => $carryLabels, 'servers' => \App\Models\Server::query()->orderBy('name')->get(['id', 'name']),
            'repo' => ScriptRepo::summary(), 'status' => ScriptRepo::status(), 'catalog' => $catalog,
            'byCategory' => collect($catalog['scripts'])->groupBy(fn ($s) => $s->category)->sortKeys(),
            'publicKey' => SshKey::publicKey(), 'fingerprint' => SshKey::fingerprint(),
            'recent' => ScriptRun::query()->latest('id')->limit(6)->get(),
        ]);
    }

    /** How LabMan logs in: its SSH key, the run user, the reachability check and the Copy SSH defaults. */
    public function access()
    {
        return view('scripts.access', [
            'servers' => \App\Models\Server::query()->orderBy('name')->get(['id', 'name']),
            'publicKey' => SshKey::publicKey(), 'fingerprint' => SshKey::fingerprint(),
            'values' => \App\Support\Settings::all(),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'repo_url' => ['required', 'string', 'max:500'], 'branch' => ['nullable', 'string', 'max:100'],
            'username' => ['nullable', 'string', 'max:100'], 'token' => ['nullable', 'string', 'max:500'], 'credential_id' => ['nullable', 'integer'],
        ]);

        // A pasted link to a folder or file on a git host is cut back to the repository and branch.
        $parsed = RepoUrl::parse($v['repo_url']);
        $url = $parsed['repo_url'] ?? $v['repo_url'];
        $branch = filled($v['branch'] ?? null) ? $v['branch'] : ($parsed['branch'] ?? 'main');

        try {
            // The list's "no token" choice arrives as an empty value.
            $credential = $request->has('credential_id') ? (\App\Support\Vault::find($request->input('credential_id')) ?? false) : null;
            ScriptRepo::save($url, $branch, $v['username'] ?? null, $v['token'] ?? null, $credential);
        } catch (ScriptException $e) {
            throw ValidationException::withMessages(['repo_url' => $e->getMessage()]);
        }

        try {
            $commit = ScriptRepo::pull();
        } catch (ScriptException $e) {
            return redirect()->route('scripts.index')->withErrors(['scripts' => 'Saved, but the first pull failed: '.$e->getMessage()]);
        }

        $count = count(ScriptRepo::catalog()['scripts']);

        return redirect()->route('scripts.index')->with('status', "Connected. Pulled {$count} script(s) at ".substr($commit, 0, 8).'.');
    }

    /** Check one server (the page asks for them one at a time, so it loads first and fills in as answers arrive). */
    public function checkOne(\App\Models\Server $server): \Illuminate\Http\JsonResponse
    {
        set_time_limit(60);

        return response()->json(\App\Scripts\SshCheck::one($server))->header('Cache-Control', 'no-store');
    }

    public function disconnect(): RedirectResponse
    {
        ScriptRepo::forget();

        return redirect()->route('scripts.index')->with('status', 'LabMan no longer pulls a scripts repository. The history of runs is kept.');
    }

    public function pull(): RedirectResponse
    {
        try {
            $commit = ScriptRepo::pull();
        } catch (ScriptException $e) {
            return redirect()->route('scripts.index')->withErrors(['scripts' => $e->getMessage()]);
        }

        return redirect()->route('scripts.index')->with('status', 'Pulled: now at '.substr($commit, 0, 8).'.');
    }

    /** Make LabMan's SSH key. Replacing an existing one locks LabMan out of every machine until they have the new key. */
    public function generateKey(Request $request): RedirectResponse
    {
        if (SshKey::exists() && ! $request->boolean('replace')) {
            return redirect()->route('machines.access')->withErrors(['scripts' => 'LabMan already has a key. Tick "replace" to make a new one (every machine then needs the new public key).']);
        }

        try {
            SshKey::generate();
        } catch (ScriptException $e) {
            return redirect()->route('machines.access')->withErrors(['scripts' => $e->getMessage()]);
        }

        return redirect()->route('machines.access')->with('status', 'Made a new SSH key for LabMan. Add its public key to the machines.');
    }
}
