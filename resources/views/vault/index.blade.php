@extends('layouts.admin')

@section('title', 'Vault')

@section('admin')
    <x-page-head title="Vault">
        Logins and tokens you name once and pick wherever LabMan needs them. They are stored encrypted and never shown again, exported or returned over MCP.
        <x-slot:actions><a class="btn btn-primary" href="{{ route('vault.create') }}">Add credential</a></x-slot:actions>
    </x-page-head>

    @if ($credentials->isEmpty())
        <div class="card empty">Nothing saved yet. <a href="{{ route('vault.create') }}">Add the first one</a>.</div>
    @else
        <table class="plain">
            <thead><tr><th>Name</th><th>User name</th><th>Used by</th><th></th></tr></thead>
            <tbody>
                @foreach ($credentials as $c)
                    <tr>
                        <td><strong>{{ $c->name }}</strong></td>
                        <td data-label="User name" class="mono">{{ $c->username ?: '—' }}</td>
                        <td data-label="Used by">{{ isset($uses[$c->id]) ? implode(', ', $uses[$c->id]) : 'Not used' }}</td>
                        <td class="row-actions">
                            <a href="{{ route('vault.edit', $c) }}">Edit</a>
                            @unless (isset($uses[$c->id]))
                                <form method="POST" action="{{ route('vault.destroy', $c) }}">@csrf @method('DELETE') <button class="btn btn-small btn-danger" type="submit" data-confirm="Delete this credential?">Delete</button></form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
