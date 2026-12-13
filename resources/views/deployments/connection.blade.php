@extends('layouts.admin')

@section('title', 'Coolify connection')

@section('admin')
    <h1>Coolify connection</h1>
    <p class="muted">The tokens are stored encrypted and never shown again, exported or readable over MCP.</p>

    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('coolify.connect') }}" class="card">
        @csrf
        <label for="url">Coolify address</label>
        <input id="url" type="url" name="url" value="{{ old('url', $url) }}" placeholder="https://coolify.example.com" required>
        <label for="token">Coolify API token <span class="muted">(abilities: read and deploy only){{ $hasToken ? ', saved; leave blank to keep it' : '' }}</span></label>
        <input id="token" type="password" name="token" autocomplete="off">
        <label for="github_token">GitHub token <span class="muted">(fine-grained, read-only Contents on the repositories you track){{ $hasGithub ? ', saved; leave blank to keep it' : '' }}</span></label>
        <input id="github_token" type="password" name="github_token" autocomplete="off">
        <label for="interval">Check branches every (seconds)</label>
        <input id="interval" type="number" name="interval" min="5" max="3600" value="{{ old('interval', $interval) }}">
        <label class="check"><input type="checkbox" name="verify_tls" value="1" @checked($verifyTls)> Verify Coolify's TLS certificate</label>
        <button class="primary" type="submit">Save and test</button>
    </form>

    @if ($url)
        <div class="toolbar">
            <form method="POST" action="{{ route('coolify.test') }}">@csrf <button class="btn" type="submit">Test</button></form>
            <form method="POST" action="{{ route('coolify.disconnect') }}">@csrf @method('DELETE') <button class="btn-danger" type="submit" data-confirm="Remove the Coolify address and both tokens?">Disconnect</button></form>
        </div>
    @endif
@endsection
