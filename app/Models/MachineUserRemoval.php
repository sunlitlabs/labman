<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An account LabMan did not make, queued to lose its keys, sudo rights and login on one machine. */
class MachineUserRemoval extends Model
{
    protected $fillable = ['server_id', 'username', 'state', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
