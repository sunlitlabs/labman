<?php

namespace App\Scripts;

use App\Machine\UserSync;
use App\Models\ScriptRun;
use App\Models\ScriptRunHost;
use App\Models\Server;
use Illuminate\Support\Collection;
use Symfony\Component\Process\Process;

/**
 * Creates runs (the audit record, with the exact script text and values) and carries them out, one machine at a time.
 * A run is made in the web request and executed by `php artisan labman:run`, started detached, so a long run does not
 * hold a page open and survives it closing.
 */
final class Runner
{
    /** The most output kept for one machine; beyond it the run goes on but the rest is dropped. */
    public const MAX_OUTPUT = 1_000_000;

    /**
     * A run of a script from the repository.
     *
     * @param  array<string, string>  $values  validated by Params::validate()
     * @param  Collection<int, Server>  $servers
     * @param  ?string  $commit  the repository commit the caller reviewed: the run is refused if the repository moved on
     *
     * @throws ScriptException
     */
    public static function forScript(Script $script, array $values, Collection $servers, bool $dryRun, string $actor, string $source, ?string $commit = null, string $note = '', ?string $targetLabel = null): ScriptRun
    {
        if ($servers->isEmpty()) {
            throw new ScriptException('Choose at least one server or group to run on.');
        }
        if ($dryRun && ! $script->dryRun) {
            throw new ScriptException("\"{$script->name}\" has no dry run: it either only reads, or always acts.");
        }
        $head = ScriptRepo::head();
        if ($commit !== null && $commit !== '' && $head !== null && $commit !== $head) {
            throw new ScriptException('The scripts repository changed since you looked at this script (it is now at '.substr($head, 0, 8).', you saw '.substr($commit, 0, 8).'). Review it again.');
        }
        $current = ScriptRepo::find($script->key);
        if ($current === null || $current->sha() !== $script->sha()) {
            throw new ScriptException("\"{$script->name}\" changed in the repository meanwhile. Review it again.");
        }

        return self::create([
            'kind' => 'script', 'script_key' => $script->key, 'script_name' => $script->name, 'script_commit' => $head, 'script_sha' => $script->sha(),
            'script_body' => $script->body, 'options' => $script->options(), 'params' => $values, 'dry_run' => $dryRun,
        ], $servers->map(fn (Server $s) => [$s, null]), $actor, $source, $note, $targetLabel ?? Targets::label($servers));
    }

    /**
     * A run of the machine-users sync: a dry run (what would change) or the real thing. A real run can be made from a
     * dry run, and only goes ahead on the machines whose desired state is exactly what the dry run showed.
     *
     * @param  Collection<int, Server>  $servers
     *
     * @throws ScriptException
     */
    public static function forUsers(Collection $servers, bool $dryRun, string $actor, string $source, ?ScriptRun $preview = null, string $note = '', ?string $targetLabel = null): ScriptRun
    {
        if (! $dryRun) {
            // A preview with a machine that could not be reached (status error) still counts: that machine is skipped below.
            if ($preview === null || $preview->kind !== 'users' || ! $preview->dry_run || ! in_array($preview->status, ['success', 'error'], true) || $preview->created_at->lt(now()->subHours(2))) {
                throw new ScriptException('Preview the changes first (and apply within two hours of the preview), so you see what will happen before it does.');
            }
        }

        $items = collect();
        foreach ($servers as $server) {
            $spec = UserSync::specFor($server);
            if ($spec === null) {
                continue;
            }
            if (! $dryRun) {
                $seen = $preview->hosts()->where('server_id', $server->id)->where('status', 'success')->first();
                if ($seen === null) {
                    continue; // not part of the preview, or it could not be previewed (unreachable): left alone, and shown as not up to date
                }
                if ($seen->spec_hash !== $spec['hash']) {
                    throw new ScriptException("The users for {$server->name} changed since the preview. Preview again.");
                }
            }
            $items->push([$server, $spec]);
        }

        if ($items->isEmpty()) {
            throw new ScriptException('No machine has anything to do: no machine users are assigned to the chosen machines, and none were taken back.');
        }

        return self::create([
            'kind' => 'users', 'script_name' => 'Machine users', 'script_sha' => hash('sha256', (string) file_get_contents(resource_path('remote/users.sh'))),
            'options' => ['shell' => 'sh', 'sudo' => true, 'timeout' => 300, 'changes' => ! $dryRun], 'dry_run' => $dryRun, 'preview_run_id' => $preview?->id,
        ], $items, $actor, $source, $note, $targetLabel ?? Targets::label($items->map(fn ($i) => $i[0])));
    }

    /** @param Collection<int, array{0: Server, 1: ?array<string, mixed>}> $items */
    private static function create(array $attributes, Collection $items, string $actor, string $source, string $note, string $label): ScriptRun
    {
        $run = ScriptRun::create($attributes + ['status' => 'queued', 'target_label' => $label, 'note' => $note !== '' ? mb_substr($note, 0, 200) : null, 'actor' => mb_substr($actor, 0, 150), 'source' => $source]);

        foreach ($items->values() as $i => [$server, $spec]) {
            $run->hosts()->create([
                'server_id' => $server->id, 'host_name' => $server->name, 'address' => $server->address, 'position' => $i, 'status' => 'queued',
                'spec' => $spec['lines'] ?? null, 'spec_hash' => $spec['hash'] ?? null,
            ]);
        }

        return $run;
    }

    /** Start a run in the background (or right now when `labman.scripts.inline` is on, as in tests). */
    public static function dispatch(ScriptRun $run): void
    {
        if (config('labman.scripts.inline')) {
            self::execute($run);

            return;
        }

        $cmd = 'nohup '.escapeshellarg((string) config('labman.scripts.php', 'php')).' '.escapeshellarg(base_path('artisan')).' labman:run '.(int) $run->id.' >>'.escapeshellarg(storage_path('logs/labman-run.log')).' 2>&1 &';
        Process::fromShellCommandline($cmd)->run();
    }

    /** Carry out a queued run. Safe to call twice: only the first caller gets to run it. */
    public static function execute(ScriptRun $run): void
    {
        $claimed = ScriptRun::query()->whereKey($run->id)->where('status', 'queued')->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $run->refresh();
        $transport = app(Transport::class);
        $failed = false;
        $stopped = false;

        foreach ($run->hosts()->get() as $host) {
            if (self::stopRequested($run)) {
                $stopped = true;
                $host->update(['status' => 'skipped', 'finished_at' => now()]);

                continue;
            }

            $ok = self::executeHost($run, $host, $transport);
            $failed = $failed || ! $ok;
            if ($host->fresh()->status === 'stopped') {
                $stopped = true;
            }
        }

        $run->update(['status' => $stopped ? 'stopped' : ($failed ? 'error' : 'success'), 'finished_at' => now()]);
    }

    private static function executeHost(ScriptRun $run, ScriptRunHost $host, Transport $transport): bool
    {
        $host->update(['status' => 'running', 'started_at' => now()]);
        $server = $host->server_id ? Server::find($host->server_id) : null;

        if ($server === null) {
            $host->update(['status' => 'error', 'exit_code' => 255, 'output' => "The server no longer exists.\n", 'finished_at' => now()]);

            return false;
        }

        $buffer = '';
        $truncated = false;
        $lastSave = microtime(true);
        $lastCheck = microtime(true);
        $stopped = false;
        $save = function () use ($host, $run, &$buffer) {
            $host->forceFill(['output' => $buffer])->save();
            ScriptRun::query()->whereKey($run->id)->update(['updated_at' => now()]); // proof the run is alive, for sweep()
        };

        try {
            $options = $run->options ?? [];
            if ($run->kind === 'users') {
                $spec = UserSync::specFor($server);
                if ($spec === null || $spec['hash'] !== $host->spec_hash) {
                    throw new ScriptException('The machine users for this server changed after the run was made, so nothing was done. Make a new run.');
                }
                $payload = UserSync::payload($server, $spec['lines'], $run->dry_run, $run->id);
            } else {
                $payload = Payload::build($options, (string) $run->script_body, (array) $run->params, ['run_id' => $run->id, 'host' => $server->name, 'script' => (string) $run->script_key, 'dry_run' => $run->dry_run]);
            }

            $exit = $transport->run($server, $payload['command'], $payload['stdin'], function (string $chunk) use (&$buffer, &$truncated, &$lastSave, &$lastCheck, &$stopped, $save, $run): bool {
                if (strlen($buffer) < self::MAX_OUTPUT) {
                    $buffer .= $chunk;
                } elseif (! $truncated) {
                    $truncated = true;
                    $buffer .= "\n[LabMan] Output stopped here: more than ".self::MAX_OUTPUT." bytes. The run continues.\n";
                }
                if (microtime(true) - $lastSave >= 1.0) {
                    $save();
                    $lastSave = microtime(true);
                }
                if (microtime(true) - $lastCheck >= 1.5) {
                    $lastCheck = microtime(true);
                    if (self::stopRequested($run)) {
                        $stopped = true;
                    }
                }

                return ! $stopped;
            }, (int) ($options['timeout'] ?? 900));
        } catch (ScriptException $e) {
            $buffer .= ($buffer !== '' && ! str_ends_with($buffer, "\n") ? "\n" : '').'[LabMan] '.$e->getMessage()."\n";
            $exit = 255;
        } catch (\Throwable $e) {
            report($e);
            $buffer .= ($buffer !== '' && ! str_ends_with($buffer, "\n") ? "\n" : '').'[LabMan] '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)."\n";
            $exit = 255;
        }

        $status = $stopped ? 'stopped' : ($exit === 0 ? 'success' : 'error');
        $host->forceFill(['output' => $buffer, 'truncated' => $truncated, 'exit_code' => $exit, 'status' => $status, 'finished_at' => now()])->save();

        if ($run->kind === 'users' && ! $run->dry_run && $host->spec !== null) {
            UserSync::recordApplied($server, (string) $host->spec, (string) $host->spec_hash, $buffer, $exit === 0);
        }

        return $status === 'success';
    }

    private static function stopRequested(ScriptRun $run): bool
    {
        return (bool) ScriptRun::query()->whereKey($run->id)->value('stop_requested');
    }

    /** Ask a run to stop: after the machine it is on, or sooner if the connection lets it. */
    public static function requestStop(ScriptRun $run): void
    {
        if (! $run->isFinished()) {
            $run->update(['stop_requested' => true]);
            // A run nobody has picked up yet is simply cancelled.
            if (ScriptRun::query()->whereKey($run->id)->where('status', 'queued')->update(['status' => 'stopped', 'finished_at' => now()])) {
                $run->hosts()->where('status', 'queued')->update(['status' => 'skipped']);
            }
        }
    }

    /** Close runs that were lost (the container restarted mid-run, or the process never started). */
    public static function sweep(): int
    {
        $lost = ScriptRun::query()->where(function ($q) {
            $q->where('status', 'running')->where('updated_at', '<', now()->subMinutes(30));
        })->orWhere(function ($q) {
            $q->where('status', 'queued')->where('created_at', '<', now()->subMinutes(5));
        })->get();

        foreach ($lost as $run) {
            $run->hosts()->whereIn('status', ['queued', 'running'])->get()->each(function ($h) {
                $note = "[LabMan] This run was lost: it ".($h->status === 'queued' ? 'never started (the background process did not start)' : 'stopped reporting (the container probably restarted)').". Nothing more was done on this machine. See storage/logs/labman-run.log.\n";
                $h->forceFill(['status' => 'error', 'output' => ((string) $h->output).$note, 'finished_at' => now()])->save();
            });
            $run->update(['status' => 'error', 'finished_at' => now()]);
        }

        return $lost->count();
    }
}
