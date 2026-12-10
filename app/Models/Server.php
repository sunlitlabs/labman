<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Server extends Model
{
    protected $fillable = [
        'name', 'address', 'domain', 'group', 'ports', 'ssh_user', 'run_user', 'ssh_port', 'notes', 'inventory_host',
        'monitor', 'check_ssh', 'icon', 'extra_domains', 'zone_id', 'on_dashboard', 'alternates',
    ];

    protected $attributes = [
        'on_dashboard' => true,
        'monitor' => true,
        'check_ssh' => true,
    ];

    protected static function booted(): void
    {
        // Every server is in a zone; one that is not placed explicitly goes to the default zone.
        static::creating(function (Server $server) {
            $server->zone_id ??= \App\Support\Zones::defaultId();
        });
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    protected function casts(): array
    {
        return [
            'ports' => 'array',
            'extra_domains' => 'array',
            'alternates' => 'array',
            'checks' => 'array',
            'ssh_port' => 'integer',
            'monitor' => 'boolean',
            'on_dashboard' => 'boolean',
            'check_ssh' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /** http://<address>, to open the machine's own web page (its IP stays reachable when a name or DNS is the problem). */
    public function addressUrl(): string
    {
        return 'http://'.\App\Support\Hosts::forUrl($this->address);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** TCP ports to probe: the SSH port first (unless it is switched off), then the extra ones. @return list<int> */
    public function checkPorts(): array
    {
        $ports = array_map('intval', $this->ports ?? []);
        if ($this->check_ssh) {
            array_unshift($ports, (int) $this->ssh_port ?: 22);
        }

        return array_values(array_unique($ports));
    }

    /**
     * "ssh [-p PORT] [user@]host", built only from stored (validated) fields.
     * The host is the domain when settings say so and the server has one.
     */
    public function sshCommand(): string
    {
        $host = (Settings::get('ssh_target') === 'domain' && $this->domain) ? $this->domain : $this->address;
        $user = $this->ssh_user ?: (string) Settings::get('ssh_user', '');

        $parts = ['ssh'];
        $port = (int) $this->ssh_port ?: 22;
        if ($port !== 22) {
            $parts[] = '-p '.$port;
        }
        $parts[] = ($user !== '' ? $user.'@' : '').$host;

        return implode(' ', $parts);
    }
}
