@extends('layouts.admin')

@section('title', 'Coolify connection')

@section('admin')
    <h1>Coolify connection</h1>
    <p class="muted">The tokens come from the <a href="{{ route('vault.index') }}">vault</a>: encrypted, and never shown again, exported or readable over MCP.</p>

    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('coolify.connect') }}" class="card">
        @csrf
        <label for="url">Coolify address</label>
        <input id="url" type="url" name="url" value="{{ old('url', $url) }}" placeholder="https://coolify.example.com" required>
        <label for="token_credential_id">Coolify API token <span class="muted">(abilities: read and deploy only)</span></label>
        @include('partials.credential-select', ['id' => 'token_credential_id', 'field' => 'token_credential_id', 'kind' => 'token', 'current' => $tokenId])
        <label for="github_credential_id">GitHub token <span class="muted">(fine-grained, read-only Contents on the repositories you track)</span></label>
        @include('partials.credential-select', ['id' => 'github_credential_id', 'field' => 'github_credential_id', 'kind' => 'token', 'current' => $githubId])
        <label for="interval">Check branches every (seconds)</label>
        <input id="interval" type="number" name="interval" min="5" max="3600" value="{{ old('interval', $interval) }}">
        <label class="check"><input type="checkbox" name="verify_tls" value="1" @checked($verifyTls)> Verify Coolify's TLS certificate</label>
        <button class="primary" type="submit">Save and test</button>
    </form>

    @if ($url)
        <div class="toolbar">
            <form method="POST" action="{{ route('coolify.test') }}">@csrf <button class="btn" type="submit">Test</button></form>
            <form method="POST" action="{{ route('coolify.disconnect') }}">@csrf @method('DELETE') <button class="btn-danger" type="submit" data-confirm="Disconnect Coolify? The tokens stay in the vault.">Disconnect</button></form>
        </div>
    @endif
@endsection
