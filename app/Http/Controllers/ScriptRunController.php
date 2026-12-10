<?php

namespace App\Http\Controllers;

use App\Models\ScriptRun;
use App\Scripts\Params;
use App\Scripts\Runner;
use App\Scripts\ScriptException;
use App\Scripts\ScriptRepo;
use App\Scripts\SshKey;
use App\Scripts\Targets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: run a script (choose, review, confirm), follow it live, and the history of everything that was run. */
class ScriptRunController extends Controller
{
    /** Step 1: choose where to run it and with which values. */
    public function form(Request $request, string $key)
    {
        ScriptRepo::refresh();
        $script = ScriptRepo::find($key) ?? abort(404);

        return view('scripts.run', [
            'script' => $script, 'targets' => Targets::choices(), 'hasKey' => SshKey::exists(),
            'old' => session()->getOldInput() + [
                'servers' => (array) $request->query('servers', []), 'groups' => (array) $request->query('groups', []),
                'param' => (array) $request->query('param', []), 'note' => (string) $request->query('note', ''),
            ],
        ]);
    }

    /** Step 2: say exactly what will happen. */
    public function confirm(Request $request, string $key)
    {
        ScriptRepo::refresh(true);
        $script = ScriptRepo::find($key) ?? abort(404);

        try {
            $in = $this->input($request);
            $values = Params::validate($script, $in['param']);
            $servers = Targets::resolve($in['servers'], $in['groups']);
            if ($in['dry_run'] && ! $script->dryRun) {
                throw new ScriptException("\"{$script->name}\" has no dry run.");
            }
        } catch (ScriptException $e) {
            return redirect()->route('scripts.run', $key)->withErrors(['scripts' => $e->getMessage()])->withInput($request->except('_token'));
        }

        return view('scripts.confirm', [
            'script' => $script, 'values' => $values, 'servers' => $servers, 'in' => $in, 'commit' => ScriptRepo::head(),
            'runAs' => $script->runAs ? ($values[$script->runAs] ?? null) : null,
        ]);
    }

    /** Step 3: make the run and start it. */
    public function start(Request $request, string $key): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm the run to start it.']);
        ScriptRepo::refresh(true); // if the repository moved since the review, the commit check below refuses the run
        $script = ScriptRepo::find($key) ?? abort(404);

        try {
            $in = $this->input($request);
            $values = Params::validate($script, $in['param']);
            $servers = Targets::resolve($in['servers'], $in['groups']);
            $run = Runner::forScript($script, $values, $servers, $in['dry_run'], (string) $request->user()->name, 'ui', (string) $request->input('commit'), $in['note'], Targets::label($servers, $in['groups']));
        } catch (ScriptException $e) {
            return redirect()->route('scripts.run', $key)->withErrors(['scripts' => $e->getMessage()])->withInput($request->except('_token'));
        }

        Runner::dispatch($run);

        return redirect()->route('runs.show', $run)->with('status', 'Run started.');
    }

    public function show(ScriptRun $run)
    {
        $lines = $run->combinedLines();

        return view('scripts.run-show', ['run' => $run, 'hosts' => $run->hosts()->get(), 'lines' => $lines, 'preview' => $run->preview_run_id ? ScriptRun::find($run->preview_run_id) : null]);
    }

    /** Polled by the run page: the status and any output lines after `since`. */
    public function status(Request $request, ScriptRun $run): JsonResponse
    {
        $lines = $run->combinedLines();
        $since = max(0, (int) $request->query('since', 0));

        return response()->json([
            'status' => $run->status, 'finished' => $run->isFinished(), 'total' => count($lines), 'lines' => array_slice($lines, $since),
            'hosts' => $run->hosts()->get(['host_name', 'status', 'exit_code'])->map(fn ($h) => ['name' => $h->host_name, 'status' => $h->status, 'exit' => $h->exit_code]),
        ])->header('Cache-Control', 'no-store');
    }

    public function stop(ScriptRun $run): RedirectResponse
    {
        Runner::requestStop($run);

        return redirect()->route('runs.show', $run)->with('status', 'Stop requested: the run ends after the machine it is on.');
    }

    /** The audit trail. */
    public function index(Request $request)
    {
        $q = ScriptRun::query()->latest('id');
        foreach (['status', 'kind'] as $f) {
            if (filled($request->query($f))) {
                $q->where($f, $request->query($f));
            }
        }
        if (filled($request->query('script'))) {
            $q->where('script_key', $request->query('script'));
        }
        if (filled($request->query('who'))) {
            $q->where('actor', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('who')).'%');
        }
        if (filled($request->query('host'))) {
            $q->whereHas('hosts', fn ($h) => $h->where('host_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('host')).'%'));
        }

        return view('scripts.history', [
            'runs' => $q->paginate(25)->withQueryString(),
            'keys' => ScriptRun::query()->whereNotNull('script_key')->distinct()->orderBy('script_key')->pluck('script_key'),
            'filters' => $request->only(['status', 'kind', 'script', 'who', 'host']),
        ]);
    }

    /** @return array{servers: list<string>, groups: list<string>, param: array<string, mixed>, dry_run: bool, note: string} */
    private function input(Request $request): array
    {
        return [
            'servers' => array_values(array_filter(array_map('strval', (array) $request->input('servers', [])))),
            'groups' => array_values(array_filter(array_map('strval', (array) $request->input('groups', [])))),
            'param' => array_filter((array) $request->input('param', []), fn ($v) => $v !== null),
            'dry_run' => $request->boolean('dry_run'),
            'note' => mb_substr(trim((string) $request->input('note', '')), 0, 200),
        ];
    }
}
