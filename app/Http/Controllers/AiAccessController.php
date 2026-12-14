<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\Request;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Mcp\McpSettings;

/**
 * AI access (MCP). Admins switch the two addresses and sign-in on Settings > AI access and see every token;
 * anyone who may connect has their own page for personal (read-only) tokens.
 */
class AiAccessController extends Controller
{
    public function settings()
    {
        return view('settings.mcp', self::addresses() + [
            'tokens' => ApiToken::with('user')->orderBy('id')->get(),
            'personal' => McpSettings::on(McpSettings::PERSONAL),
            'system' => McpSettings::on(McpSettings::SYSTEM),
            'signIn' => McpSettings::on(McpSettings::OAUTH),
            'insecure' => ! str_starts_with(McpOAuth::rootUrl(), 'https://'),
        ]);
    }

    public function update(Request $request)
    {
        // An unticked box sends nothing, so every switch is read from the one form that holds them all.
        foreach ([McpSettings::PERSONAL => 'personal', McpSettings::SYSTEM => 'system', McpSettings::OAUTH => 'oauth'] as $switch => $field) {
            McpSettings::set($switch, $request->boolean($field));
        }

        return redirect()->route('settings.mcp')->with('status', 'Saved.');
    }

    public function mine(Request $request)
    {
        abort_unless(McpOAuth::allows($request->user()), 404);

        return view('ai.index', self::addresses() + [
            'tokens' => ApiToken::query()->where('user_id', $request->user()->id)->orderBy('id')->get(),
            'personal' => McpOAuth::allowsPersonal($request->user()),
            'connections' => McpOAuth::enabled() ? McpOAuth::connections($request->user()->id) : collect(),
        ]);
    }

    /** A personal token of one's own: read-only, whoever makes it. */
    public function storeToken(Request $request)
    {
        abort_unless(McpOAuth::allowsPersonal($request->user()), 404);

        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        [$token, $plain] = ApiToken::issue($request->user(), $data['name'], ApiToken::SCOPE_READ);

        return self::created($token, $plain, 'ai.index');
    }

    public function destroyToken(Request $request, int $token)
    {
        ApiToken::query()->where('user_id', $request->user()->id)->findOrFail($token)->delete();

        return redirect()->route('ai.index')->with('status', 'Token revoked.');
    }

    /** The page that shows a new token once. It is rendered directly, so the plain text is never stored. */
    public static function created(ApiToken $token, string $plain, string $back)
    {
        $addresses = self::addresses();

        return response()
            ->view('tokens.created', [
                'token' => $token,
                'plain' => $plain,
                'endpoint' => $token->scope === ApiToken::SCOPE_ADMIN ? $addresses['systemUrl'] : $addresses['personalUrl'],
                'back' => $back,
            ])
            ->header('Cache-Control', 'no-store');
    }

    /** @return array{personalUrl: ?string, systemUrl: ?string, oauth: bool} */
    private static function addresses(): array
    {
        return [
            'personalUrl' => McpOAuth::serverUrl(McpSettings::PERSONAL),
            'systemUrl' => McpOAuth::serverUrl(McpSettings::SYSTEM),
            'oauth' => McpOAuth::enabled(),
        ];
    }
}
