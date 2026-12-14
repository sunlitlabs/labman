@extends('layouts.app')

@section('title', 'Connected apps')

@section('content')
    <div class="wide">
        <h1>Connected apps</h1>
        <p class="muted">Apps you allowed to use LabMan as you. Disconnecting one signs it out right away.</p>
        @if (session('status') === 'connected-app-revoked') <div class="flash" role="status">Disconnected.</div> @endif

        @forelse ($connections as $connection)
            <div class="card">
                <p><strong>{{ $connection->client_name }}</strong></p>
                <p class="muted">Connected {{ \Illuminate\Support\Carbon::parse($connection->authorized_at)->diffForHumans() }}</p>
                <form method="POST" action="{{ route('foundation.connected-apps.destroy', $connection->client_id) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn-danger">Disconnect</button>
                </form>
            </div>
        @empty
            <p class="muted">Nothing is connected.</p>
        @endforelse
        <p><a href="{{ route('ai.index') }}">AI access</a></p>
    </div>
@endsection
