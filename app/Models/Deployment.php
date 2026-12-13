<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deployment extends Model
{
    public const ACTIVE = ['queued', 'in_progress'];

    protected $fillable = ['tracked_app_id', 'commit', 'message', 'trigger', 'coolify_uuid', 'status', 'url', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function app(): BelongsTo
    {
        return $this->belongsTo(TrackedApp::class, 'tracked_app_id');
    }
}
