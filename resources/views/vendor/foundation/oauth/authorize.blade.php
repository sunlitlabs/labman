{{-- LabMan's own consent page (the package's uses inline styles, which the CSP blocks). --}}
@extends('layouts.app')

@section('title', 'Authorize '.$client->name)

@php($redirectHost = parse_url((string) $request->query('redirect_uri', ''), PHP_URL_HOST))

@section('content')
    <div class="narrow">
        <h1>Authorize {{ $client->name }}?</h1>
        <div class="card">
            <p>{{ $client->name }} wants to use LabMan as you, through its connector.
                @if ($redirectHost) You will be sent back to <strong>{{ $redirectHost }}</strong>. @endif</p>
            <p class="muted">On the personal address it reads what you can see.@if ($user->isAdmin()) On the system address it can do everything you can as an admin.@endif</p>
            <p class="muted">Signed in as {{ $user->name }} ({{ $user->email }}). You can disconnect it at any time under AI access.</p>
            <div class="actions">
                <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                    @csrf
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button class="primary" type="submit">Authorize</button>
                </form>
                <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                    @csrf @method('DELETE')
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit">Cancel</button>
                </form>
            </div>
        </div>
    </div>
@endsection
