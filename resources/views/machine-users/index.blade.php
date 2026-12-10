@extends('layouts.admin')

@section('title', 'Machine users')

@section('admin')
    <h1>Machine users</h1>
    <p class="muted">
        The accounts, SSH keys and sudo rights LabMan keeps on your machines. Say who gets an account, with which public keys, and where
        (every machine, a group, or particular servers). LabMan previews the changes machine by machine, and applies exactly what you saw.
        It never deletes an account: taking one back removes the keys and sudo rights LabMan gave it, and disables an account LabMan itself created.
    </p>

    @if ($errors->has('machine_users'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('machine_users') }}</li></ul></div>
    @endif
    @unless ($hasKey)
        <div class="notice">LabMan has no SSH key yet, so it cannot reach the machines. <a href="{{ route('machines.access') }}">Make one</a> first.</div>
    @endunless

    <div class="toolbar">
        <a class="btn btn-primary" href="{{ route('machine-users.create') }}">Add a machine user</a>
        @if ($users->isNotEmpty())
            <form method="POST" action="{{ route('machine-users.preview') }}">@csrf <input type="hidden" name="everything" value="1"> <button class="btn" type="submit" @disabled(! $hasKey)>Preview the changes on every machine</button></form>
        @endif
        @if ($last) <a href="{{ route('runs.show', $last) }}" class="muted">Last: run #{{ $last->id }} ({{ $last->status }})</a> @endif
    </div>

    <h2>Machines</h2>
    <p class="muted">Open a machine to see the accounts it really has (including ones LabMan did not make), take access from extras, and apply the changes there.</p>
    <table class="plain">
        <thead><tr><th>Machine</th><th>Group</th><th>LabMan users</th><th>Status</th><th></th></tr></thead>
        <tbody>
            @foreach ($servers->sortBy('name') as $s)
                @php($st = \App\Machine\UserSync::state($s))
                <tr>
                    <td><strong>{{ $s->name }}</strong> <span class="muted mono">{{ $s->address }}</span></td>
                    <td class="muted">{{ $s->group }}</td>
                    <td>{{ \App\Machine\UserSync::desiredFor($s)->pluck('username')->implode(', ') ?: 'none' }}</td>
                    <td>
                        @if ($st['state'] === 'current') <span class="pill pill-up">up to date</span>
                        @elseif ($st['state'] === 'failed') <span class="pill pill-degraded">not up to date</span> <span class="muted">last attempt failed {{ $st['at']?->diffForHumans() }}</span>
                        @elseif ($st['state'] === 'pending') <span class="pill pill-degraded">not up to date</span>
                        @else <span class="muted">nothing to do</span> @endif
                    </td>
                    <td><a class="btn" href="{{ route('machine-users.machine', $s) }}">Open</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Users</h2>
    @if ($users->isEmpty())
        <div class="card empty">No machine users yet. Add one, give it a public key and choose where it lives.</div>
    @else
        <div class="rows">
            @foreach ($users as $u)
                @php($where = $u->targets->map(fn ($t) => match ($t->kind) { 'all' => 'every machine', 'group' => 'group '.$t->value, default => ($servers[(int) $t->value]->name ?? 'a removed server') })->implode(', '))
                <div class="plan-item">
                    <div class="plan-head">
                        <div>
                            <strong class="mono">{{ $u->username }}</strong>
                            @if ($u->full_name) <span>{{ $u->full_name }}</span> @endif
                            @if (! $u->enabled) <span class="pill pill-degraded">disabled</span> @endif
                            @if ($u->sudo) <span class="pill pill-unknown">sudo</span> @endif
                            <div class="muted">{{ $u->keys->count() }} key(s) · {{ $where !== '' ? $where : 'nowhere yet' }} · on {{ $u->hosts->where('state', 'active')->count() }} machine(s)</div>
                        </div>
                        <div class="actions">
                            <a class="btn" href="{{ route('machine-users.edit', $u) }}">Edit</a>
                            <form method="POST" action="{{ route('machine-users.destroy', $u) }}">@csrf @method('DELETE') <button class="btn-danger" type="submit" data-confirm>Delete</button></form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
