@extends('layouts.admin')

@section('title', 'API token created')

@section('focus', '1')
@section('crumb', 'AI access')
@section('crumb_url', route($back))

@section('admin')
    <div class="wide">
        <h1>API token created</h1>
        <div class="flash" role="status">
            Copy this token now. It is shown only once and LabMan stores just a hash of it.
        </div>

        <div class="card">
            <div class="field">
                <label for="token">{{ $token->name }} <span class="hint">({{ $token->scope === 'admin' ? 'system access' : 'personal' }})</span></label>
                <input id="token" type="text" readonly value="{{ $plain }}" class="mono" autocomplete="off">
            </div>
            <p><button type="button" class="btn" data-copy="{{ $plain }}">Copy token</button></p>

            <h2>Connect an MCP client</h2>
            <p class="muted">Address: <code>{{ $endpoint }}</code> (Streamable HTTP, bearer token).</p>
            <p class="muted">Claude Code:</p>
            <pre class="code">claude mcp add --transport http labman {{ $endpoint }} --header "Authorization: Bearer {{ $plain }}"</pre>
            <p class="muted">Any client that takes a JSON config:</p>
            <pre class="code">{ "mcpServers": { "labman": { "type": "http", "url": "{{ $endpoint }}", "headers": { "Authorization": "Bearer {{ $plain }}" } } } }</pre>

            @if ($token->scope === 'admin')
                <p class="hint">This token can do everything an administrator can: change servers, services, settings and users, run scripts, push to Nginx Proxy Manager and make more tokens. It stops working if you are disabled or demoted.</p>
            @else
                <p class="hint">This token only reads what you can see in LabMan.</p>
            @endif

            <a class="btn btn-primary" href="{{ route($back) }}">Done</a>
        </div>
    </div>
@endsection
