<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineUserKey extends Model
{
    protected $fillable = ['machine_user_id', 'label', 'key_type', 'key_data', 'fingerprint'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(MachineUser::class, 'machine_user_id');
    }

    /** The line that goes into authorized_keys: type, key and the label as a comment. */
    public function line(): string
    {
        return trim($this->key_type.' '.$this->key_data.($this->label ? ' '.$this->label : ''));
    }
}
