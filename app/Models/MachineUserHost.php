<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A record that LabMan put this account on this machine. Only accounts it made may it ever lock again. */
class MachineUserHost extends Model
{
    public $timestamps = false;

    protected $fillable = ['machine_user_id', 'server_id', 'created_by_labman', 'state', 'applied_hash', 'applied_at'];

    protected function casts(): array
    {
        return ['created_by_labman' => 'boolean', 'applied_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(MachineUser::class, 'machine_user_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
