<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoolifyLink extends Model
{
    protected $fillable = ['uuid', 'kind', 'service_id', 'ignored'];

    protected function casts(): array
    {
        return ['ignored' => 'boolean'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
