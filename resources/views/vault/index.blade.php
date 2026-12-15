@extends('layouts.admin')

@section('title', 'Vault')

@section('admin')
    <h1>Vault</h1>
    <p class="muted">Logins and tokens you name once and pick wherever LabMan needs them. They are stored encrypted and never shown again, exported or returned over MCP. Changing one here changes it everywhere it is used.</p>
    <p><a class="btn primary" href="{{ route('vault.create') }}">+ New credential</a></p>

    @forelse ($credentials as $c)
        <div class="card">
            <div class="toolbar">
                <div>
                    <h2>{{ $c->name }}</h2>
                    @if ($c->username) <span class="mono">{{ $c->username }}</span> · @endif
                    <span class="muted">{{ isset($uses[$c->id]) ? 'Used by '.implode(', ', $uses[$c->id]) : 'Not used' }}</span>
                </div>
                <div class="actions">
                    <a class="btn" href="{{ route('vault.edit', $c) }}">Edit</a>
                    @unless (isset($uses[$c->id]))
                        <form method="POST" action="{{ route('vault.destroy', $c) }}">@csrf @method('DELETE') <button class="btn-danger" type="submit" data-confirm="Delete this credential?">Delete</button></form>
                    @endunless
                </div>
            </div>
        </div>
    @empty
        <p class="muted">Nothing saved yet.</p>
    @endforelse
@endsection
