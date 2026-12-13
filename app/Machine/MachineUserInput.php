<?php

namespace App\Machine;

use App\Support\Slug;
use App\Models\MachineUser;
use App\Models\Server;
use App\Scripts\SshKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Validation and saving of a machine user, shared by the web form and the MCP tools. Omitted fields keep their value. */
final class MachineUserInput
{
    public const USERNAME = '/^[a-z_][a-z0-9_-]{0,31}$/';

    /** Names that must never be managed from here. */
    public const RESERVED = ['root', 'daemon', 'bin', 'sys', 'sync', 'nobody', 'sshd', 'www-data', 'systemd-network', 'messagebus'];

    /**
     * @param  array<string, mixed>  $in  username, full_name, shell, sudo, enabled, notes, keys (text with one key per line, or a list),
     *                                    all (bool), groups (list), servers (list of ids or names)
     *
     * @throws ValidationException
     */
    public static function save(array $in, ?MachineUser $user = null): MachineUser
    {
        $errors = [];
        $data = [];

        if ($user === null || array_key_exists('username', $in)) {
            $username = trim((string) ($in['username'] ?? ''));
            if (! preg_match(self::USERNAME, $username)) {
                $errors['username'] = 'The login name is lower-case letters, digits, _ and -, starting with a letter or _, at most 32 characters.';
            } elseif (in_array($username, self::RESERVED, true)) {
                $errors['username'] = "'{$username}' is a system account and cannot be managed here.";
            } elseif (MachineUser::query()->where('username', $username)->when($user, fn ($q) => $q->whereKeyNot($user->id))->exists()) {
                $errors['username'] = 'There is already a machine user with this login name.';
            } elseif ($user !== null && $username !== $user->username && $user->hosts()->exists()) {
                $errors['username'] = 'This account is already on machines, so its login name cannot change. Disable it and make a new one.';
            }
            $data['username'] = $username;
        }

        if (array_key_exists('full_name', $in)) {
            $name = trim((string) $in['full_name']);
            if (strlen($name) > 100 || preg_match('/[\r\n\t:,=]/', $name)) {
                $errors['full_name'] = 'The full name is one line of at most 100 characters, without : , or =.';
            }
            $data['full_name'] = $name !== '' ? $name : null;
        }

        if (array_key_exists('shell', $in) || $user === null) {
            $shell = (string) ($in['shell'] ?? '/bin/bash');
            if (! in_array($shell, UserSync::SHELLS, true)) {
                $errors['shell'] = 'The shell must be one of: '.implode(', ', UserSync::SHELLS).'.';
            }
            $data['shell'] = $shell;
        }

        foreach (['sudo' => false, 'enabled' => true] as $flag => $default) {
            if (array_key_exists($flag, $in)) {
                $data[$flag] = filter_var($in[$flag], FILTER_VALIDATE_BOOLEAN);
            } elseif ($user === null) {
                $data[$flag] = $default;
            }
        }

        if (array_key_exists('notes', $in)) {
            $data['notes'] = filled($in['notes']) ? mb_substr(trim((string) $in['notes']), 0, 1000) : null;
        }

        $keys = null;
        if (array_key_exists('keys', $in)) {
            try {
                $keys = PublicKey::parseMany(is_array($in['keys']) ? implode("\n", array_map('strval', $in['keys'])) : (string) $in['keys']);
            } catch (\InvalidArgumentException $e) {
                $errors['keys'] = $e->getMessage();
            }
        }

        $targets = null;
        if (array_key_exists('all', $in) || array_key_exists('groups', $in) || array_key_exists('servers', $in)) {
            try {
                $targets = self::targets($in, $user);
            } catch (\InvalidArgumentException $e) {
                $errors['targets'] = $e->getMessage();
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $data, $keys, $targets) {
            $user = $user ? tap($user)->update($data) : MachineUser::create($data);

            if ($keys !== null) {
                $user->keys()->delete();
                foreach ($keys as $k) {
                    $user->keys()->create(['label' => $k['label'], 'key_type' => $k['type'], 'key_data' => $k['data'], 'fingerprint' => $k['fingerprint']]);
                }
            }
            if ($targets !== null) {
                $user->targets()->delete();
                foreach ($targets as [$kind, $value]) {
                    $user->targets()->create(['kind' => $kind, 'value' => $value]);
                }
            }

            return $user->load(['keys', 'targets']);
        });
    }

    /**
     * Where the account should exist. Anything not mentioned keeps its current setting.
     *
     * @param  array<string, mixed>  $in
     * @return list<array{0: string, 1: string}>
     *
     * @throws \InvalidArgumentException
     */
    private static function targets(array $in, ?MachineUser $user): array
    {
        $current = $user?->targets ?? collect();
        $all = array_key_exists('all', $in) ? filter_var($in['all'], FILTER_VALIDATE_BOOLEAN) : $current->contains('kind', 'all');
        $groups = array_key_exists('groups', $in) ? array_values(array_filter(array_map('strval', (array) $in['groups']))) : $current->where('kind', 'group')->pluck('value')->all();
        $servers = array_key_exists('servers', $in) ? (array) $in['servers'] : $current->where('kind', 'server')->pluck('value')->all();

        $out = [];
        if ($all) {
            $out[] = ['all', ''];
        }

        $known = Server::query()->whereNotNull('group')->pluck('group')->map(fn ($g) => Slug::group($g))->unique()->all();
        foreach ($groups as $g) {
            $slug = Slug::group($g);
            if (! in_array($slug, $known, true)) {
                throw new \InvalidArgumentException("There is no server group '{$g}'.");
            }
            $out[] = ['group', $slug];
        }

        foreach ($servers as $ref) {
            $server = is_numeric($ref) ? Server::find((int) $ref) : Server::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $ref))])->first();
            $server ?? throw new \InvalidArgumentException("There is no server '{$ref}'.");
            $out[] = ['server', (string) $server->id];
        }

        // Machines left out of "every machine" or a group stay left out unless they are now named.
        foreach ($current->where('kind', 'except') as $t) {
            if (! in_array(['server', $t->value], $out, true)) {
                $out[] = ['except', $t->value];
            }
        }

        // one row per target
        return array_values(array_map('unserialize', array_unique(array_map('serialize', $out))));
    }

    /** Put an account on one machine, or take it off, without disturbing where else it lives. */
    public static function setOnServer(MachineUser $user, Server $server, bool $on): void
    {
        $user->targets()->whereIn('kind', ['server', 'except'])->where('value', (string) $server->id)->delete();
        $user->load('targets');
        $already = UserSync::isAssigned($user, $server);

        if ($on && ! $already) {
            $user->targets()->create(['kind' => 'server', 'value' => (string) $server->id]);
        } elseif (! $on && $already) {
            $user->targets()->create(['kind' => 'except', 'value' => (string) $server->id]);
        }
        $user->load('targets');
    }

    /**
     * Take an account found on a machine into LabMan, with the sudo right and public keys it has there, assigned to
     * that machine only (so no key or right spreads anywhere by itself).
     *
     * @throws \InvalidArgumentException
     */
    public static function adopt(Server $server, string $username): MachineUser
    {
        $found = collect(UserSync::lastScan($server)['accounts'] ?? [])->firstWhere('name', $username)
            ?? throw new \InvalidArgumentException("'{$username}' was not found on {$server->name}. Scan the machine first.");
        if ($username === SshKey::runUser($server)) {
            throw new \InvalidArgumentException("LabMan logs in as '{$username}', so it is not managed from here.");
        }
        if ($user = MachineUser::query()->where('username', $username)->first()) {
            self::setOnServer($user->load('targets'), $server, true);

            return $user;
        }
        if (! preg_match(self::USERNAME, $username) || in_array($username, self::RESERVED, true)) {
            throw new \InvalidArgumentException("'{$username}' is not a login name LabMan can manage.");
        }

        $keys = array_values(array_filter($found['key_lines'] ?? [], fn ($line) => PublicKey::fingerprintOf($line) !== null));

        return self::save([
            'username' => $username,
            'shell' => in_array($found['shell'], UserSync::SHELLS, true) ? $found['shell'] : '/bin/bash',
            'sudo' => $found['sudo'] !== 'no',
            'keys' => $keys,
            'servers' => [$server->id],
        ]);
    }

    /** Can this account be deleted? Only when LabMan has nothing left on any machine to take back. */
    public static function canDelete(MachineUser $user): bool
    {
        return ! $user->hosts()->where('state', 'active')->exists();
    }
}
