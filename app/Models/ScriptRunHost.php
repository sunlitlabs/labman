<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScriptRunHost extends Model
{
    protected $fillable = [
        'script_run_id', 'server_id', 'host_name', 'address', 'position', 'status', 'exit_code', 'output', 'truncated',
        'spec', 'spec_hash', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return ['truncated' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ScriptRun::class, 'script_run_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
