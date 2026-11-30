<?php

namespace App\Mcp;

use App\Models\ApiToken;
use App\Models\User;

/**
 * Who is calling: the user, and how they got in. A LabMan API token is as strong as its scope
 * (read or admin); an OAuth connector (Claude custom connector) acts as the person who approved it,
 * so it can change things only when that person is an admin.
 */
final class McpContext
{
    public function __construct(public readonly User $user, public readonly ?ApiToken $token = null) {}

    public static function for(?User $user): ?self
    {
        if ($user === null) {
            return null;
        }

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        return new self($user, $token instanceof ApiToken ? $token : null);
    }

    public function actor(): User
    {
        return $this->user;
    }

    public function canWrite(): bool
    {
        return $this->token !== null
            ? $this->token->scope === ApiToken::SCOPE_ADMIN
            : $this->user->isAdmin();
    }

    /** How this caller is named in logs, e.g. "MCP (my token)". */
    public function label(): string
    {
        return 'MCP ('.($this->token?->name ?? 'connected app: '.$this->user->name).')';
    }
}
