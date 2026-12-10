<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An account LabMan manages on machines: the login name, its SSH keys, whether it may sudo, and where it exists. */
class MachineUser extends Model
{
    protected $fillable = ['username', 'full_name', 'shell', 'sudo', 'enabled', 'notes'];

    protected function casts(): array
    {
        return ['sudo' => 'boolean', 'enabled' => 'boolean'];
    }

    public function keys(): HasMany
    {
        return $this->hasMany(MachineUserKey::class)->orderBy('id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(MachineUserTarget::class)->orderBy('kind')->orderBy('value');
    }

    public function hosts(): HasMany
    {
        return $this->hasMany(MachineUserHost::class);
    }

    /** Is this account on any machine now (or still waiting to be taken back)? */
    public function isDeployed(): bool
    {
        return $this->hosts()->where('state', 'active')->exists();
    }
}
