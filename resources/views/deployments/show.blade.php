@extends('layouts.admin')

@section('title', $app->name)
@section('focus', '1')
@section('crumb', 'Apps')
@section('crumb_url', route('deployments.index'))

@section('admin')
    @php($state = $app->state())
    <h1>{{ $app->name }} <span class="pill pill-{{ ['up to date' => 'up', 'waiting' => 'degraded', 'failed' => 'down', 'error' => 'down'][$state] ?? 'unknown' }}">{{ $state }}</span></h1>
    <p class="muted"><span class="mono">{{ $app->repository }}</span>, branch <span class="mono">{{ $app->branch }}</span>.
        @if ($app->checked_at) Checked {{ $app->checked_at->diffForHumans() }}. @endif
        @if ($state === 'deploying') Refresh to follow the deployment. @endif</p>

    @if ($errors->has('deploy') || $errors->has('confirm'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('deploy') ?: $errors->first('confirm') }}</li></ul></div>
    @endif
    @if ($app->error)
        <div class="notice">{{ $app->error }} LabMan waits longer between tries until it works again.</div>
    @endif

    <div class="card">
        <ul class="changes">
            <li><span class="field">Deployed</span> <span class="mono">{{ $app->deployed_commit ? substr($app->deployed_commit, 0, 8) : 'unknown' }}</span></li>
            <li><span class="field">Newest</span> <span class="mono">{{ $app->latest_commit ? substr($app->latest_commit, 0, 8) : 'unknown' }}</span> {{ $app->latest_message }}</li>
            @if ($app->behind() && $app->waiting_commits)
                <li><span class="field">Waiting ({{ $app->waiting }})</span>
                    <ul>@foreach ($app->waiting_commits as $c) <li><span class="mono">{{ substr($c['sha'], 0, 8) }}</span> {{ $c['message'] }}</li> @endforeach</ul></li>
            @endif
        </ul>
    </div>

    @if ($state !== 'deploying')
        <form method="POST" action="{{ route('deployments.deploy', $app) }}" class="card actions">
            @csrf
            <label class="check"><input type="checkbox" name="confirm" value="1" required> Deploy {{ $app->behind() ? 'the newest commit' : 'again' }} to Coolify now</label>
            <button class="primary" type="submit">Deploy</button>
        </form>
    @endif

    <div class="toolbar">
        <form method="POST" action="{{ route('deployments.check', $app) }}">@csrf <button class="btn" type="submit">Check now</button></form>
    </div>

    <form method="POST" action="{{ route('deployments.update', $app) }}" class="card">
        @csrf @method('PUT')
        <label for="mode">Mode</label>
        <select id="mode" name="mode">
            <option value="manual" @selected($app->mode === 'manual')>Manual: wait for me</option>
            <option value="auto" @selected($app->mode === 'auto')>Automatic: deploy new commits</option>
        </select>
        <label for="branch">Branch</label>
        <input id="branch" type="text" name="branch" value="{{ $app->branch }}">
        @if ($app->mode !== 'auto' && $app->behind())
            <label class="check"><input type="checkbox" name="confirm" value="1"> If I turn automatic on, deploy the newest commit now</label>
        @endif
        <button class="btn" type="submit">Save</button>
        <p class="muted">Changing the branch puts the app back into manual mode. An app that deploys LabMan itself is best left manual.</p>
    </form>

    <h2>History</h2>
    @if ($history->isEmpty())
        <p class="muted">No deployments recorded yet.</p>
    @else
        <table class="plain">
            <thead><tr><th>Commit</th><th>Result</th><th>Who</th><th>Started</th><th>Finished</th></tr></thead>
            <tbody>
                @foreach ($history as $d)
                    <tr>
                        <td><span class="mono">{{ substr($d->commit, 0, 8) }}</span> {{ $d->message }} @if ($d->url) <a href="{{ $d->url }}" target="_blank" rel="noopener">Coolify</a> @endif</td>
                        <td><span class="pill pill-{{ ['finished' => 'up', 'failed' => 'down', 'cancelled-by-user' => 'degraded', 'skipped' => 'degraded'][$d->status] ?? 'unknown' }}">{{ $d->status }}</span></td>
                        <td>{{ $d->trigger }}</td>
                        <td class="muted">{{ $d->started_at?->format('Y-m-d H:i') }}</td>
                        <td class="muted">{{ $d->finished_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <form method="POST" action="{{ route('deployments.destroy', $app) }}">@csrf @method('DELETE')
        <button class="btn-danger" type="submit" data-confirm="Stop tracking {{ $app->name }}? Its history in LabMan is removed. Coolify is not changed.">Stop tracking</button>
    </form>
@endsection
