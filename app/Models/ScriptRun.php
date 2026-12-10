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
        }

        return $lines;
    }

    public function duration(): ?int
    {
        return $this->started_at ? (int) $this->started_at->diffInSeconds($this->finished_at ?? now()) : null;
    }
}
