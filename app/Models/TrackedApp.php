<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** A Coolify application LabMan watches: its repository branch, and whether new commits deploy by themselves. */
class TrackedApp extends Model
{
    protected $fillable = [
        'uuid', 'name', 'repository', 'branch', 'mode', 'deployed_commit', 'latest_commit', 'latest_message', 'etag',
        'waiting', 'waiting_commits', 'error', 'failures', 'next_check_at', 'checked_at',
    ];

    protected $attributes = ['mode' => 'manual', 'waiting' => 0, 'failures' => 0];

    protected function casts(): array
    {
        return ['waiting_commits' => 'array', 'next_check_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    /** The LabMan services this app deploys. */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'coolify_links', 'uuid', 'service_id', 'uuid', 'id')->orderBy('name');
    }

    /** The state as a colour and a few words, the same everywhere it is shown. @return array{tone: string, text: string} */
    public function badge(): array
    {
        return match ($this->state()) {
            'deploying' => ['tone' => 'busy', 'text' => 'deploying'],
            'up to date' => ['tone' => 'up', 'text' => 'up to date'],
            'waiting' => ['tone' => 'degraded', 'text' => $this->waiting ? "{$this->waiting} to deploy" : 'waiting'],
            'failed' => ['tone' => 'down', 'text' => 'deploy failed'],
            'error' => ['tone' => 'down', 'text' => 'check failed'],
            default => ['tone' => 'unknown', 'text' => 'not checked'],
        };
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class)->latest('id');
    }

    /** When the version now deployed went out, if LabMan has that deployment on record. */
    public function deployedAt(): ?Carbon
    {
        $d = $this->deployed_commit === null ? null
            : $this->deployments()->where('commit', $this->deployed_commit)->where('status', 'finished')->first();

        return $d?->finished_at ?? $d?->started_at;
    }

    /** The deployment Coolify has not finished yet, if any. */
    public function running(): ?Deployment
    {
        return $this->deployments()->whereIn('status', Deployment::ACTIVE)->first();
    }

    /** Apps whose branch has a commit that Coolify has not deployed. */
    public function scopeBehind(Builder $query): Builder
    {
        return $query->whereNotNull('latest_commit')->where(fn (Builder $q) => $q->whereNull('deployed_commit')->orWhereColumn('latest_commit', '<>', 'deployed_commit'));
    }

    public function behind(): bool
    {
        return $this->latest_commit !== null && $this->latest_commit !== $this->deployed_commit;
    }

    /** One word for the list: what state this app is in. */
    public function state(): string
    {
        if ($this->running()) {
            return 'deploying';
        }
        if ($this->error !== null) {
            return 'error';
        }
        if (! $this->behind()) {
            return $this->latest_commit === null ? 'unknown' : 'up to date';
        }
        $last = $this->deployments()->where('commit', $this->latest_commit)->first();

        return $last && $last->status !== 'finished' ? 'failed' : 'waiting';
    }
}
