<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolException;
use App\Models\Credential;
use App\Support\Vault;

/** The credential vault over MCP. Secrets can be saved and used by name, never read back. */
final class VaultTools
{
    /** @return list<Tool> */
    public static function all(): array
    {
        return [
            new Tool('credential_list', 'List vault credentials', 'The named logins and tokens in the vault: name, user name, and where each is used. Passwords and tokens are never returned.',
                [], [], 'admin', true, false, function () {
                    $uses = Vault::uses();

                    return ['credentials' => Credential::query()->orderBy('name')->get()->map(fn (Credential $c) => [
                        'name' => $c->name, 'username' => Vault::find($c->id)?->username, 'used_by' => $uses[$c->id] ?? [],
                    ])->all()];
                }),

            new Tool('credential_save', 'Save a vault credential', 'Add a credential, or change the one with this name (everything using it then uses the new value). username is for logins; leave it out for a token. The secret passes through this conversation; adding it on the LabMan Vault page avoids that.',
                ['name' => Tool::str('A name to pick it by.'), 'username' => Tool::str('User name or e-mail (empty string clears it).'), 'secret' => Tool::str('Password or token. Required for a new one; omit to keep the saved one.')],
                ['name'], 'admin', false, true, function (array $a) {
                    $name = trim((string) $a['name']);
                    $secret = (string) ($a['secret'] ?? '');
                    $credential = Credential::query()->where('name', $name)->first();
                    if ($name === '' || mb_strlen($name) > 100 || mb_strlen($secret) > 4000 || mb_strlen((string) ($a['username'] ?? '')) > 255) {
                        throw new ToolException('Give a name of up to 100 characters (user name up to 255, secret up to 4000).');
                    }
                    if ($credential === null && $secret === '') {
                        throw new ToolException('A new credential needs a secret.');
                    }
                    $data = ['name' => $name] + ($secret === '' ? [] : ['secret' => $secret])
                        + (array_key_exists('username', $a) ? ['username' => $a['username'] ?: null] : []);
                    $credential === null ? $credential = Credential::create($data) : $credential->update($data);

                    return ['saved' => $credential->name, 'used_by' => Vault::uses()[$credential->id] ?? []];
                }),

            new Tool('credential_delete', 'Delete a vault credential', 'Delete a credential that nothing uses.',
                ['name' => Tool::str('The credential\'s name.')], ['name'], 'admin', false, true, function (array $a) {
                    $credential = self::named((string) $a['name']);
                    $uses = Vault::uses()[$credential->id] ?? [];
                    if ($uses !== []) {
                        throw new ToolException("'{$credential->name}' is in use by ".implode(', ', $uses).'.');
                    }
                    $credential->delete();

                    return ['deleted' => $credential->name];
                }),
        ];
    }

    /**
     * The credential a connection tool was asked to use. Sending one to an address it has not been used
     * with needs confirm, so that nothing but the user can redirect a saved password.
     */
    public static function pick(string $name, string $url, bool $confirm, bool $needsUsername = false): Credential
    {
        $credential = self::named($name);
        if ($needsUsername && blank($credential->username)) {
            throw new ToolException("'{$credential->name}' has no user name, and this login needs one.");
        }
        if (! Vault::knows($credential, $url) && ! $confirm) {
            throw new ToolException("'{$credential->name}' has not been used with that address before. Ask the user, then call again with confirm true.");
        }

        return $credential;
    }

    private static function named(string $name): Credential
    {
        $id = Credential::query()->where('name', $name)->value('id');

        return Vault::find($id) ?? throw new ToolException("There is no readable credential '{$name}'. Use credential_list.");
    }
}
