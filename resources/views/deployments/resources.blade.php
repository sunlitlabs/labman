@extends('layouts.admin')

@section('title', 'Coolify resources')

@section('admin')
    <h1>Coolify resources</h1>
    <p class="muted">What Coolify is running. Link each one to a LabMan service, add it as a new one, or ignore it. Existing services are never changed or removed, and nothing is pushed to the proxy or DNS from here.</p>

    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div>
    @endif
    @if ($problem)
        <div class="errors" role="alert"><ul><li>{{ $problem }}</li></ul></div>
    @elseif (! $connected)
        <div class="card empty">Coolify is not connected yet. <a href="{{ route('coolify.connection') }}">Connect it</a>.</div>
    @elseif ($resources === [])
        <div class="card empty">Coolify lists nothing for this token.</div>
    @endif

    @foreach ($resources as $r)
        <div class="card">
            <p><strong>{{ $r['name'] }}</strong> <span class="pill pill-unknown">{{ $r['kind'] }}</span>
                <span class="pill pill-{{ $r['state'] === 'linked' ? 'up' : ($r['state'] === 'ignored' ? 'unknown' : 'degraded') }}">{{ $r['state'] }}</span></p>
            <p class="muted">
                {{ $r['status'] ?: 'status unknown' }}
                @if ($r['server']) · on {{ $r['server'] }} @endif
                @if ($r['ports']) · port {{ implode(', ', $r['ports']) }} @endif
                @if ($r['domains']) · {{ implode(', ', $r['domains']) }} @endif
                @if ($r['service']) · <a href="{{ route('services.edit', $r['service']) }}">{{ $r['service']->name }}</a> @endif
            </p>

            @if ($r['state'] === 'unlinked')
                <form method="POST" action="{{ route('coolify.resource', $r['uuid']) }}" class="actions" x-data x-unsaved>
                    @csrf
                    <select name="service_id" aria-label="Service to link to {{ $r['name'] }}">
                        <option value="">Link to a service…</option>
                        @foreach ($services as $s) <option value="{{ $s->id }}" @selected($r['suggestion'] && $r['suggestion']->id === $s->id)>{{ $s->name }}</option> @endforeach
                    </select>
                    <button class="btn" type="submit" name="action" value="link">Link</button>
                    <button class="btn" type="submit" name="action" value="ignore">Ignore</button>
                    @if ($r['suggestion']) <span class="muted">Looks like {{ $r['suggestion']->name }}.</span> @endif
                </form>
                <details>
                    <summary>Add to LabMan as a new service</summary>
                    <form method="POST" action="{{ route('coolify.resource', $r['uuid']) }}" x-data x-unsaved>
                        @csrf
                        <label>Name <input type="text" name="name" value="{{ $r['name'] }}" required></label>
                        <label>Server
                            <select name="server_id"><option value="">None</option>@foreach ($servers as $s) <option value="{{ $s->id }}" @selected($r['server_id'] === $s->id)>{{ $s->name }}</option> @endforeach</select>
                        </label>
                        <label>Port <input type="number" name="port" value="{{ $r['ports'][0] ?? '' }}" min="1" max="65535"></label>
                        <label>Scheme <select name="scheme"><option value="http">http</option><option value="https" @selected($r['scheme'] === 'https')>https</option></select></label>
                        <label>Domain <input type="text" name="domain" value="{{ $r['domains'][0] ?? '' }}"></label>
                        <label>Health path <input type="text" name="health_path" value="{{ $r['health_path'] }}"></label>
                        <button class="btn btn-primary" type="submit" name="action" value="add">Add service</button>
                    </form>
                </details>
            @else
                <form method="POST" action="{{ route('coolify.resource', $r['uuid']) }}">
                    @csrf
                    <button class="btn" type="submit" name="action" value="unignore">{{ $r['state'] === 'ignored' ? 'Stop ignoring' : 'Unlink' }}</button>
                </form>
            @endif
        </div>
    @endforeach
@endsection
