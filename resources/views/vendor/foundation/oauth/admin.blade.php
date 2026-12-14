@extends('layouts.admin')

@section('title', 'Connected apps')

@section('admin')
    <h1>Connected apps</h1>
    @if (session('status') === 'connected-app-revoked') <div class="flash" role="status">Disconnected.</div>
    @elseif (session('status') === 'connected-app-blocked') <div class="flash" role="status">Blocked. The app was signed out for everyone and can no longer connect.</div>
    @endif

    <div class="formcard">
        <h2>Connections</h2>
        @if ($connections->isEmpty())
            <p class="muted">Nobody has connected an app yet.</p>
        @else
            <table class="plain">
                <thead><tr><th>Person</th><th>App</th><th>Connected</th><th></th></tr></thead>
                <tbody>
                    @foreach ($connections as $connection)
                        <tr>
                            <td>{{ $connection->user->name ?? '#'.$connection->user_id }}</td>
                            <td>{{ $connection->client_name }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($connection->authorized_at)->diffForHumans() }}</td>
                            <td>
                                <form method="POST" action="{{ route('foundation.connected-apps.admin.revoke', [$connection->client_id, $connection->user_id]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-danger">Disconnect</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="formcard">
        <h2>Registered apps</h2>
        <p class="sub">Apps register themselves the first time someone connects. Blocking one signs it out for everyone and refuses new sign-ins.</p>
        @if ($clients->isEmpty())
            <p class="muted">No apps have registered.</p>
        @else
            <table class="plain">
                <thead><tr><th>App</th><th>Redirects to</th><th>Active tokens</th><th></th></tr></thead>
                <tbody>
                    @foreach ($clients as $client)
                        <tr>
                            <td>{{ $client->name }}</td>
                            <td>{{ collect($client->redirect_uris)->map(fn ($u) => parse_url($u, PHP_URL_HOST))->unique()->implode(', ') }}</td>
                            <td>{{ $client->active_tokens_count }}</td>
                            <td>
                                @if ($client->revoked)
                                    <span class="muted">Blocked</span>
                                @else
                                    <form method="POST" action="{{ route('foundation.connected-apps.admin.block', $client->getKey()) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn-danger" data-confirm="Block this app for everyone?">Block</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
