@extends('layouts.admin')

@section('title', $credential->exists ? 'Edit credential' : 'Add credential')

@section('form', '1')

@section('admin')
    <h1>{{ $credential->exists ? 'Edit '.$credential->name : 'Add credential' }}</h1>

    <form class="card" method="POST" action="{{ $credential->exists ? route('vault.update', $credential) : route('vault.store') }}" x-data x-unsaved>
        @csrf
        @if ($credential->exists) @method('PUT') @endif
        <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name', $credential->name) }}" placeholder="e.g. GitHub read-only">
        </div>
        <div class="field">
            <label for="username">User name or e-mail <span class="hint">leave empty for a token</span></label>
            <input id="username" name="username" type="text" maxlength="255" autocomplete="off" value="{{ old('username', $credential->username) }}">
        </div>
        <div class="field">
            <label for="secret">Password or token @if ($credential->exists)<span class="hint">leave blank to keep the saved one</span>@endif</label>
            <input id="secret" name="secret" type="password" maxlength="4000" autocomplete="new-password" @required(! $credential->exists)>
        </div>
        <div class="savebar">
            <button class="primary" type="submit">Save</button>
            <a data-unsaved-discard class="btn" href="{{ route('vault.index') }}">Cancel</a>
        </div>
    </form>
@endsection
