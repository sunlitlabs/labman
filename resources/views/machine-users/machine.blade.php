@extends('layouts.admin')

@section('title', 'Users on '.$server->name)

@section('admin')
    <p class="muted"><a href="{{ route('machine-users.index') }}">Machine users</a> / {{ $server->name }}</p>
    <h1>Users on {{ $server->name }} <span class="muted mono">{{ $server->address }}</span></h1>
    <p class="muted">
        Every account people log in with on this machine (uid 1000 and up), what LabMan wants here, and what is queued.
        Nothing changes until you preview the changes and apply them. LabMan never deletes an account: taking access away removes its
        SSH keys (a copy is kept beside the file), its sudo rights and its login shell, and keeps the home directory.
    </p>

    @if ($errors->has('machine_users'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('machine_users') }}</li></ul></div>
    @endif
    @unless ($hasKey)
        <div class="notice">LabMan has no SSH key yet, so it cannot reach the machine. <a href="{{ route('machines.access') }}">Make one</a> first.</div>
    @endunless

    @php($st = \App\Machine\UserSync::state($server))
    @if ($st['state'] === 'failed')
        <div class="notice">Not up to date: the last attempt on this machine failed {{ $st['at']?->diffForHumans() }}. If the machine is switched off or not in use, that is fine; nothing else is held up by it.</div>
    @elseif ($st['state'] === 'pending')
        <div class="notice">Not up to date: there are changes waiting to be previewed and applied.</div>
    @elseif ($st['state'] === 'current')
        <p><span class="pill pill-up">up to date</span></p>
    @endif

    <div data-scan-root data-token="{{ csrf_token() }}">
        <div class="toolbar">
            <input type="checkbox" hidden checked data-pick value="{{ $server->id }}" data-name="{{ $server->name }}" data-scan-url="{{ route('machine-users.scan', $server) }}">
            <button class="btn btn-primary" type="button" data-scan-start="all" @disabled(! $hasKey)>{{ $scan ? 'Scan again' : 'Scan this machine' }}</button>
            @if ($scan) <span class="muted">Scanned {{ \Illuminate\Support\Carbon::createFromTimestamp($scan['at'])->diffForHumans() }}</span> @endif
            @if ($last) <a href="{{ route('runs.show', $last->script_run_id) }}" class="muted">Last run here: #{{ $last->script_run_id }} ({{ $last->status }})</a> @endif
        </div>
        <p data-scan-summary role="status" aria-live="polite"></p>
        <span class="scan-state" data-scan-state="{{ $server->id }}"></span>
    </div>
    @if ($scan && $scan['error'])
        <div class="errors" role="alert"><ul><li>The last scan failed: {{ $scan['error'] }}</li></ul></div>
    @endif

    @if ($scan === null)
        <div class="card empty">Scan the machine to see the accounts it really has, including ones LabMan did not make.</div>
    @endif

    @if ($rows !== [])
        <form method="POST" action="{{ route('machine-users.removals.store', $server) }}">
            @csrf
            <table class="plain">
                <thead><tr><th></th><th>Account</th><th>Where it came from</th><th>Sudo</th><th>SSH keys</th><th>Login</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>
                                @if (! $r['managed'] && ! $r['self'] && ! $r['removal'] && ! $r['locked'])
                                    <input type="checkbox" name="accounts[]" value="{{ $r['name'] }}" aria-label="Take access from {{ $r['name'] }}">
                                @endif
                            </td>
                            <td><strong class="mono">{{ $r['name'] }}</strong> <span class="muted">uid {{ $r['uid'] }}</span></td>
                            <td>
                                @if ($r['self']) <span class="pill pill-unknown">LabMan logs in as this</span>
                                @elseif ($r['removal'] && $r['removal']->state === 'pending') <span class="pill pill-degraded">queued: take access away</span>
                                @elseif ($r['wanted']) <span class="pill pill-up">managed by LabMan</span>
                                @elseif ($r['deployed']) <span class="pill pill-degraded">LabMan will take it back</span>
                                @elseif ($r['managed']) <span class="pill pill-unknown">LabMan user, not assigned here</span> <button class="btn" type="submit" form="adopt" name="username" value="{{ $r['name'] }}">Assign here</button>
                                @else <span class="pill pill-unknown">not managed</span> <button class="btn" type="submit" form="adopt" name="username" value="{{ $r['name'] }}">Add to LabMan</button> @endif
                            </td>
                            <td>{{ $r['sudo'] === 'no' ? '' : ($r['sudo'] === 'group' ? 'yes (group)' : 'yes (sudoers rule)') }}</td>
                            <td>{{ $r['keys'] }}@if ($r['mine'] > 0) <span class="muted">({{ $r['mine'] }} from LabMan)</span> @endif</td>
                            <td>@if ($r['locked']) <span class="muted">disabled</span> @else <span class="mono muted">{{ $r['shell'] }}</span> @endif</td>
                        </tr>
                        @if ($r['removal'] && $r['removal']->state === 'pending')
                            <tr><td></td><td colspan="5"><button class="btn" type="submit" form="cancel-{{ $r['removal']->id }}">Leave {{ $r['name'] }} alone after all</button></td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
            <div class="toolbar"><button class="btn-danger" type="submit">Queue: take access away from the ticked accounts</button> <span class="muted">Only the accounts LabMan did not make can be ticked here. Edit a LabMan user to change or remove it.</span></div>
        </form>
        <form id="adopt" method="POST" action="{{ route('machine-users.adopt', $server) }}">@csrf</form>
        @foreach ($rows as $r)
            @if ($r['removal'] && $r['removal']->state === 'pending')
                <form id="cancel-{{ $r['removal']->id }}" method="POST" action="{{ route('machine-users.removals.destroy', $r['removal']) }}">@csrf @method('DELETE')</form>
            @endif
        @endforeach
    @elseif ($scan !== null)
        <p class="muted">No accounts with uid 1000 or more were found.</p>
    @endif

    @if ($notThere->isNotEmpty())
        <h2>LabMan will add</h2>
        <ul class="changes">
            @foreach ($notThere as $u)
                <li><strong class="mono">{{ $u->username }}</strong> @if ($u->sudo) <span class="pill pill-unknown">sudo</span> @endif <span class="muted">{{ $u->keys->count() }} key(s) · <a href="{{ route('machine-users.edit', $u) }}">edit</a></span></li>
            @endforeach
        </ul>
    @endif

    <h2>Changes</h2>
    @if ($spec === null)
        <p class="muted">Nothing to do on this machine: no users are assigned to it and nothing is queued.</p>
    @else
        <ul class="changes">
            @if ($spec['add']) <li><span class="field">Keep in step</span> {{ implode(', ', $spec['add']) }}</li> @endif
            @if ($spec['retire']) <li><span class="field">Take back</span> {{ implode(', ', $spec['retire']) }}</li> @endif
            @if ($spec['remove']) <li><span class="field">Take access away</span> {{ implode(', ', $spec['remove']) }}</li> @endif
        </ul>

        @if ($ready)
            <form method="POST" action="{{ route('machine-users.apply', $ready) }}" class="card actions">
                @csrf
                <input type="hidden" name="server" value="{{ $server->id }}">
                <p class="big">Preview <a href="{{ route('runs.show', $ready) }}">#{{ $ready->id }}</a> shows what would change here, and it matches what is queued now. Apply it to {{ $server->name }}?</p>
                <label class="check"><input type="checkbox" name="confirm" value="1" required> I have read the preview</label>
                <button class="btn-danger" type="submit">Apply to {{ $server->name }}</button>
            </form>
        @else
            <form method="POST" action="{{ route('machine-users.preview') }}" class="toolbar">
                @csrf
                <input type="hidden" name="servers[]" value="{{ $server->id }}">
                <button class="btn btn-primary" type="submit" @disabled(! $hasKey)>Preview the changes on {{ $server->name }}</button>
                <span class="muted">You will see exactly what would be done. Then come back here (or stay on the preview page) to apply it.</span>
            </form>
        @endif
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/scan.js') }}" defer></script>
@endpush
