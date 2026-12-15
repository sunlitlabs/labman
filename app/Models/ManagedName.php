<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A name LabMan added to an existing proxy host (one it did not create). Only a name listed here is offered for removal unprompted. */
class ManagedName extends Model
{
    protected $table = 'npm_managed_names';

    protected $fillable = ['zone_id', 'host_id', 'domain'];

    protected function casts(): array
    {
        return ['host_id' => 'integer', 'zone_id' => 'integer'];
    }
}
