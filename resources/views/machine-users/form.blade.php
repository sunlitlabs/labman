@extends('layouts.admin')

@section('title', $user->exists ? 'Edit '.$user->username : 'Add a machine user')

@section('focus', '1')
@section('crumb', 'Machine users')
@section('crumb_url', route('machine-users.index'))

@php
    $selAll = (bool) old('all', $selected['all']);
    $selGroups = (array) old('groups', $selected['groups']);
    $selServers = array_map('intval', (array) old('servers', $selected['servers']));
@endphp

@section('admin')
    <div class="wide">
        <h1>{{ $user->exists ? 'Edit '.$user->username : 'Add a machine user' }}</h1>

        @if ($errors->any())
            <div class="errors" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ $user->exists ? route('machine-users.update', $user) : route('machine-users.store') }}">
            @csrf
            @if ($user->exists) @method('PUT') @endif

            <div class="card">
                <div class="grid2 detail-grid">
                    <div class="field">
                        <label for="username">Login name <span class="hint">lower-case letters, digits, _ and -</span></label>
                        <input id="username" name="username" type="text" required maxlength="32" autocomplete="off" spellcheck="false" value="{{ old('username', $user->username) }}">
                    </div>
                    <div class="field">
                        <label for="full_name">Full name <span class="hint">optional</span></label>
                        <input id="full_name" name="full_name" type="text" maxlength="100" value="{{ old('full_name', $user->full_name) }}">
                    </div>
                    <div class="field">
                        <label for="shell">Shell <span class="hint">used when the account is created</span></label>
                        <select id="shell" name="shell">
                            @foreach ($shells as $sh)<option value="{{ $sh }}" @selected(old('shell', $user->shell) === $sh)>{{ $sh }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <label class="check"><input type="checkbox" name="sudo" value="1" @checked(old('sudo', $user->sudo))> May use sudo without a password <span class="hint">written to /etc/sudoers.d/labman-&lt;name&gt;</span></label>
                <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $user->enabled))> Enabled <span class="hint">untick to take the account back from the machines at the next apply</span></label>
            </div>

            <div class="card">
                <h2>SSH public keys</h2>
                <div class="field">
                    <label for="keys">One key per line <span class="hint">the contents of a .pub file</span></label>
                    <textarea id="keys" name="keys" rows="5" spellcheck="false" placeholder="ssh-ed25519 AAAA… you@laptop">{{ old('keys', $keysText) }}</textarea>
                    <p class="hint">LabMan keeps these in a marked block of the account's authorized_keys. Keys you added by hand outside that block are left alone.</p>
                </div>
            </div>

            <div class="card">
                <h2>Where the account lives</h2>
                <label class="check"><input type="checkbox" name="all" value="1" @checked($selAll)> Every machine <span class="hint">including ones added later</span></label>
                @if ($targets['groups'])
                    <div class="field">
                        <label>Groups</label>
                        <div class="pick">
                            @foreach ($targets['groups'] as $g)
                                <label class="check"><input type="checkbox" name="groups[]" value="{{ $g['name'] }}" @checked(in_array($g['name'], $selGroups, true))> <span class="mono">{{ $g['name'] }}</span> <span class="muted">{{ $g['count'] }} server(s)</span></label>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="field">
                    <label>Servers</label>
                    <div class="pick">
                        @foreach ($targets['servers'] as $s)
                            <label class="check"><input type="checkbox" name="servers[]" value="{{ $s['id'] }}" @checked(in_array($s['id'], $selServers, true))> {{ $s['name'] }} <span class="muted mono">{{ $s['address'] }}</span>@if ($s['group']) <span class="muted">{{ $s['group'] }}</span>@endif</label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="savebar">
                <button class="primary" type="submit">Save</button>
                <a class="btn" href="{{ route('machine-users.index') }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection
