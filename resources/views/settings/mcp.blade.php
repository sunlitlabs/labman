@extends('layouts.admin')

@section('title', 'AI access (MCP)')

@section('form', '1')

@section('admin')
    <h1>AI access (MCP)</h1>
    <p class="muted">Let an AI assistant (Claude, Claude Code or any MCP client) use LabMan.</p>

    <form method="POST" action="{{ route('settings.mcp.update') }}" class="formcard" x-data x-unsaved>
        @csrf @method('PUT')
        <h2>What is switched on</h2>
        <label class="check">
            <input type="checkbox" name="personal" value="1" @checked($personal)>
            <span><strong>Personal access</strong>: <code>{{ $personalUrl }}</code><br>
                <span class="muted">Anyone with an account reads what they can see in LabMan. Nothing can be changed here.</span></span>
        </label>
        <label class="check">
            <input type="checkbox" name="system" value="1" @checked($system)>
            <span><strong>System access</strong>: <code>{{ $systemUrl }}</code><br>
                <span class="muted">Admins manage LabMan: servers, services, users, proxies, scripts and the rest.</span></span>
        </label>
        <label class="check">
            <input type="checkbox" name="oauth" value="1" @checked($signIn)>
            <span><strong>Sign-in (OAuth)</strong><br>
                <span class="muted">Claude and ChatGPT connect by signing in to LabMan, without a pasted token.</span></span>
        </label>
        @if ($insecure)
            <p class="hint">APP_URL is not https. Claude and ChatGPT only connect to an https address.</p>
        @endif
        <div class="actions"><button class="primary" type="submit">Save</button></div>
    </form>

    <div class="formcard">
        <h2>API tokens</h2>
        <p class="sub">Each client gets its own token. A <strong>personal</strong> token works on the personal address and only reads. A <strong>system access</strong> token also works on the system address and can do what an administrator can.</p>

        @if ($tokens->isNotEmpty())
            <table class="plain">
                <thead><tr><th>Name</th><th>Access</th><th>Token</th><th>Owner</th><th>Last used</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tokens as $token)
                        <tr>
                            <td>{{ $token->name }}</td>
                            <td><span class="tag">{{ $token->scope === 'admin' ? 'system' : 'personal' }}</span></td>
                            <td class="mono">{{ $token->token_prefix }}…</td>
                            <td>{{ $token->user?->name }}</td>
                            <td>@if ($token->last_used_at)<x-when :at="$token->last_used_at" />@else never @endif</td>
                            <td>
                                <form method="POST" action="{{ route('tokens.destroy', $token) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-danger" type="submit" data-confirm="Revoke this token?">Revoke</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">No tokens yet.</p>
        @endif

        <form method="POST" action="{{ route('tokens.store') }}" class="grid2 token-form" x-data x-unsaved>
            @csrf
            <div class="field">
                <label for="token_name">New token name</label>
                <input id="token_name" name="name" type="text" maxlength="60" required placeholder="e.g. Claude on my laptop">
            </div>
            <div class="field">
                <label for="token_scope">Access</label>
                <select id="token_scope" name="scope">
                    <option value="read">Personal: read only</option>
                    <option value="admin">System access: everything an admin can do</option>
                </select>
            </div>
            <div><button class="primary" type="submit">Create token</button></div>
        </form>
    </div>

    @include('partials.mcp-connect')

    @if ($oauth)
        <p><a href="{{ route('foundation.connected-apps.admin') }}">Apps connected by sign-in</a></p>
    @endif

    <p class="hint">Tokens are shown once, when created, and only a hash is stored. Put LabMan behind HTTPS before using tokens over a network.</p>
@endsection
