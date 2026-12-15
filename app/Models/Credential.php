<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named login or token in the vault. Username and secret are encrypted; the secret is never shown again. */
class Credential extends Model
{
    protected $fillable = ['name', 'username', 'secret', 'hosts'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['username' => 'encrypted', 'secret' => 'encrypted', 'hosts' => 'array'];
    }
}
