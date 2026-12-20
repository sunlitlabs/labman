@extends('layouts.app')

@section('title', 'AI access')

@section('content')
    <div class="wide">
        <h1>AI access</h1>
        <p class="muted">Let an AI assistant read LabMan as you. It sees what you can see and changes nothing.</p>

        @unless ($personal)
            <div class="card"><p>Personal access is switched off. An admin can turn it on under Settings, AI access.</p></div>
        @else
            <div class="formcard">
                <h2>Your tokens</h2>
                @if ($tokens->isNotEmpty())
                    <table class="plain">
                        <thead><tr><th>Name</th><th>Token</th><th>Last used</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($tokens as $token)
                                <tr>
                                    <td>{{ $token->name }}</td>
                                    <td class="mono">{{ $token->token_prefix }}…</td>
                                    <td>@if ($token->last_used_at)<x-when :at="$token->last_used_at" />@else never @endif</td>
                                    <td>
                                        <form method="POST" action="{{ route('ai.tokens.destroy', $token) }}">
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

                <form method="POST" action="{{ route('ai.tokens.store') }}" class="grid2 token-form" x-data x-unsaved>
                    @csrf
                    <div class="field">
                        <label for="token_name">New token name</label>
                        <input id="token_name" name="name" type="text" maxlength="60" required placeholder="e.g. Claude on my laptop">
                    </div>
                    <div><button class="primary" type="submit">Create token</button></div>
                </form>
            </div>

            @include('partials.mcp-connect', ['system' => false])
        @endunless

        @if ($connections->isNotEmpty())
            <p><a href="{{ route('foundation.connected-apps') }}">Apps connected by sign-in ({{ $connections->count() }})</a></p>
        @endif
    </div>
@endsection
