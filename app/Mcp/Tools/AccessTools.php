<?php

namespace App\Mcp\Tools;

use App\Icons\Icons;
use App\Mcp\McpContext;
use App\Mcp\Tool;
use App\Mcp\ToolException;
use App\Models\ApiToken;
use App\Models\Notice;
use App\Models\User;
use Sunlit\Foundation\Mcp\McpOAuth;

/** API tokens, connected apps, notices and icon names over MCP. All admin only. */
final class AccessTools
{
    /** @return list<Tool> */
    public static function all(): array
    {
        return [
            new Tool('api_tokens_list', 'List API tokens', 'Every API token: id, name, scope, owner and when it was last used. The tokens themselves are not stored and cannot be shown.',
                [], [], 'admin', true, false, fn (array $a, McpContext $ctx) => ['tokens' => ApiToken::query()->with('user')->orderBy('id')->get()->map(fn (ApiToken $t) => [
                    'id' => $t->id, 'name' => $t->name, 'scope' => $t->scope, 'owner' => $t->user?->email,
                    'last_used_at' => $t->last_used_at?->toIso8601String(), 'this_connection' => $t->id === $ctx->token?->id,
                ])->all()]),

            new Tool('api_token_create', 'Create an API token', 'GIVES ACCESS TO LABMAN: makes a new API token for you. The value is returned once and stays in this conversation, so set confirm only after the user asked for it.',
                ['name' => Tool::str('What the token is for.'), 'scope' => Tool::str('read (personal address only) or admin (system access).', [ApiToken::SCOPE_READ, ApiToken::SCOPE_ADMIN]), 'confirm' => Tool::bool('Must be true: the user asked for this token.')],
                ['name', 'scope', 'confirm'], 'admin', false, true, function (array $a, McpContext $ctx) {
                    if (($a['confirm'] ?? false) !== true) {
                        throw new ToolException('Not created: set confirm to true only after the user asked for this token.');
                    }
                    $name = trim((string) $a['name']);
                    if ($name === '' || mb_strlen($name) > 60 || ! in_array($a['scope'], [ApiToken::SCOPE_READ, ApiToken::SCOPE_ADMIN], true)) {
                        throw new ToolException('Give a name (up to 60 characters) and a scope of read or admin.');
                    }
                    [$token, $plain] = ApiToken::issue($ctx->actor(), $name, $a['scope']);

                    return ['id' => $token->id, 'name' => $token->name, 'scope' => $token->scope, 'token' => $plain, 'endpoint' => url($token->scope === ApiToken::SCOPE_ADMIN ? '/mcp/system' : '/mcp'), 'note' => 'Shown only now.'];
                }),

            new Tool('api_token_revoke', 'Revoke an API token', 'Delete an API token, so whatever uses it loses access at once. The token of this connection cannot be revoked.',
                ['id' => Tool::int('Token id from api_tokens_list.')], ['id'], 'admin', false, true, function (array $a, McpContext $ctx) {
                    $token = ApiToken::find((int) $a['id']) ?? throw new ToolException('There is no token with that id. Use api_tokens_list.');
                    if ($token->id === $ctx->token?->id) {
                        throw new ToolException('That is the token you are connected with.');
                    }
                    $token->delete();

                    return ['revoked' => $token->name];
                }),

            new Tool('connected_apps_list', 'List connected apps', 'Apps signed in with OAuth (Claude custom connectors): which app, whose, and since when. Empty when OAuth is off.',
                [], [], 'admin', true, false, fn () => ['apps' => McpOAuth::enabled() ? McpOAuth::connections()->map(fn (object $c) => [
                    'client_id' => (string) $c->client_id, 'name' => $c->client_name, 'user_id' => (int) $c->user_id, 'user' => $c->user?->email,
                    'authorized_at' => $c->authorized_at?->toIso8601String(),
                ])->values()->all() : []]),

            new Tool('connected_app_revoke', 'Disconnect a connected app', 'Revoke an OAuth app\'s access for one user (user_id), or for everyone and block it (block true).',
                ['client_id' => Tool::str('From connected_apps_list.'), 'user_id' => Tool::int('Whose connection to remove.'), 'block' => Tool::bool('Remove it for everyone and block the app.')],
                ['client_id'], 'admin', false, true, function (array $a) {
                    if (! McpOAuth::enabled()) {
                        throw new ToolException('OAuth is off, so there are no connected apps.');
                    }
                    if ($a['block'] ?? false) {
                        McpOAuth::revokeClient((string) $a['client_id']);

                        return ['blocked' => (string) $a['client_id']];
                    }
                    $user = User::find((int) ($a['user_id'] ?? 0)) ?? throw new ToolException('Give the user_id from connected_apps_list, or block true.');

                    return ['revoked' => McpOAuth::revoke($user->id, (string) $a['client_id'])];
                }),

            new Tool('notices_list', 'List open notices', 'The banners admins currently see in LabMan.',
                [], [], 'admin', true, false, fn () => ['notices' => Notice::open()->map(fn (Notice $n) => ['id' => $n->id, 'kind' => $n->kind, 'title' => $n->title, 'body' => $n->body])->values()->all()]),

            new Tool('notice_dismiss', 'Dismiss a notice', 'Hide a banner for the admins. It returns if its content changes.',
                ['id' => Tool::int('Notice id from notices_list.')], ['id'], 'admin', false, false, function (array $a) {
                    $notice = Notice::find((int) $a['id']) ?? throw new ToolException('There is no notice with that id. Use notices_list.');
                    $notice->update(['dismissed_at' => now()]);

                    return ['dismissed' => $notice->title];
                }),

            new Tool('search_icons', 'Find an icon name', 'Icon names in the library that match the text, for the icon field of servers, services and zones.',
                ['query' => Tool::str('Part of a name, e.g. jelly.')], ['query'], 'admin', true, false, function (array $a) {
                    Icons::refresh();

                    return ['icons' => Icons::suggest((string) $a['query'])];
                }),
        ];
    }
}
