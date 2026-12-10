<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One run in the audit trail: a script, or a machine-users sync, on one or more machines. */
class ScriptRun extends Model
{
    public const FINISHED = ['success', 'error', 'stopped'];

    protected $fillable = [
        'kind', 'script_key', 'script_name', 'script_commit', 'script_sha', 'script_body', 'options', 'params', 'status', 'dry_run',
        'target_label', 'note', 'actor', 'source', 'preview_run_id', 'stop_requested', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array', 'params' => 'array', 'dry_run' => 'boolean', 'stop_requested' => 'boolean',
            'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    public function hosts(): HasMany
    {
        return $this->hasMany(ScriptRunHost::class)->orderBy('position');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }

    /** The CSS pill for a status. */
    public static function pill(string $status): string
    {
        return match ($status) { 'success' => 'up', 'error' => 'down', 'stopped', 'skipped' => 'degraded', default => 'unknown' };
    }

    /** Every host's output in order, one line each, with the host name in front when there are several. @return list<string> */
    /** What most likely happened when a machine failed without saying anything. */
    public static function explainSilentFailure(?int $exit): string
    {
        return match (true) {
            $exit === null => 'This machine failed without any output, and no exit code was recorded: the run was most likely lost (the container restarted, or the background process never started). Run it again; if it repeats, check storage/logs/labman-run.log and the container log.',
            $exit === 255 => 'Exit 255 with no output: LabMan could not connect over SSH or log in (wrong user or key, host unreachable, or the host key changed). Use Machines > SSH access to check this machine.',
            $exit === 124 => 'Timed out.',
            $exit === 127 => 'Exit 127: a command was not found on the machine.',
            $exit === 1 => 'Exit 1 with no output: the command failed silently. If this machine needs a password for sudo, give the run user passwordless sudo.',
            default => "Exit {$exit} with no output.",
        };
    }

    public function combinedLines(): array
    {
        $hosts = $this->hosts()->get();
        $several = $hosts->count() > 1;
        $lines = [];

        foreach ($hosts as $host) {
            if ($several) {
                $lines[] = '── '.$host->host_name.' ──';
            }
            if ($host->output !== null && $host->output !== '') {
                foreach (explode("\n", rtrim($host->output, "\n")) as $line) {
                    $lines[] = $line;
                }
            }
            if ($host->status === 'skipped' || ($host->status === 'error' && $host->exit_code !== null)) {
                $lines[] = $host->status === 'skipped' ? '(skipped)' : '(exit code '.$host->exit_code.')';
            }
            if ($host->status === 'error' && trim((string) $host->output) === '') {
                $lines[] = '[LabMan] '.self::explainSilentFailure($host->exit_code);
            }
        }

        return $lines;
    }

    public function duration(): ?int
    {
        return $this->started_at ? (int) $this->started_at->diffInSeconds($this->finished_at ?? now()) : null;
    }
}
