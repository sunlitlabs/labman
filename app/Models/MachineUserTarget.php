<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where a machine user exists: on every machine ('all'), on a group of machines ('group'), or on one ('server'). */
class MachineUserTarget extends Model
{
    public $timestamps = false;

    protected $fillable = ['machine_user_id', 'kind', 'value'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(MachineUser::class, 'machine_user_id');
    }
}
