@extends('layouts.admin')

@section('title', $app->name)
@section('focus', '1')
@section('crumb', 'Apps')
@section('crumb_url', route('deployments.index'))

@section('admin')
    @php($state = $app->state())
    @php($badge = $app->badge())
    <div class="page-head">
        <div>
            <h1>{{ $app->name }} <span class="depchip depchip-{{ $badge['tone'] }}" data-deploy="{{ $app->id }}" data-feed="{{ route('deployments.status') }}" data-reload="{{ $state === 'deploying' ? 'done' : 'start' }}">{{ $badge['text'] }}</span></h1>
            @include('partials.deploy-script')
            <p class="muted"><span class="mono">{{ $app->repository }}</span>, branch <span class="mono">{{ $app->branch }}</span>.
                @if ($app->checked_at) Checked {{ $app->checked_at->diffForHumans() }}. @endif</p>
        </div>
        <form method="POST" action="{{ route('deployments.check', $app) }}">@csrf <button class="btn" type="submit">Check now</button></form>
    </div>

    @if ($errors->has('deploy') || $errors->has('confirm'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('deploy') ?: $errors->first('confirm') }}</li></ul></div>
    @endif
    @if ($app->error)
        <div class="notice">{{ $app->error }} LabMan waits longer between tries until it works again.</div>
    @endif

    @if ($state === 'deploying')
        @php($running = $app->running())
        <section class="formcard deploy-live" data-deploy-panel="{{ $app->id }}" aria-live="polite">
            <h2><span class="spinner" aria-hidden="true"></span> Deploying <span class="mono">{{ substr($running->commit, 0, 8) }}</span></h2>
            <ol class="deploy-steps">
                <li class="done">Sent to Coolify</li>
                <li data-step="queued" class="{{ $running->status === 'queued' ? 'active' : 'done' }}">Waiting in Coolify's queue</li>
                <li data-step="in_progress" class="{{ $running->status === 'in_progress' ? 'active' : '' }}">Building and deploying</li>
                <li>Finished</li>
            </ol>
            <p class="muted">Running for <strong data-elapsed="{{ (int) abs(now()->diffInSeconds($running->started_at)) }}">…</strong>. This page updates by itself.
                <a data-deploy-log href="{{ $running->url }}" target="_blank" rel="noopener" @unless($running->url) hidden @endunless>Watch the log in Coolify</a></p>
        </section>
    @endif

    <section class="formcard">
        <dl class="facts">
            <div><dt>Deployed</dt><dd class="mono">{{ $app->deployed_commit ? substr($app->deployed_commit, 0, 8) : 'unknown' }}</dd></div>
            <div><dt>Newest</dt><dd><span class="mono">{{ $app->latest_commit ? substr($app->latest_commit, 0, 8) : 'unknown' }}</span> {{ $app->latest_message }}</dd></div>
            @if ($app->behind() && $app->waiting_commits)
                <div><dt>Waiting ({{ $app->waiting }})</dt>
                    <dd><ul class="commits">@foreach ($app->waiting_commits as $c) <li><span class="mono">{{ substr($c['sha'], 0, 8) }}</span> {{ $c['message'] }}</li> @endforeach</ul></dd></div>
            @endif
        </dl>
        @if ($state !== 'deploying')
            <form method="POST" action="{{ route('deployments.deploy', $app) }}" class="actions facts-actions">
                @csrf
                <label class="check"><input type="checkbox" name="confirm" value="1" required> Deploy {{ $app->behind() ? 'the newest commit' : 'again' }} to Coolify now</label>
                <button class="primary" type="submit">Deploy</button>
            </form>
        @endif
    </section>

    <div class="two-up">
        <section class="formcard" id="service">
            <h2>Service</h2>
            <p class="sub">The LabMan service this app deploys.</p>
            @foreach ($app->services as $service)
                @php($health = \App\Monitoring\StatusView::of($service)['state'])
                <p class="linked">
                    @include('partials.icon', ['model' => $service])
                    <a href="{{ route('services.edit', $service) }}"><strong>{{ $service->name }}</strong></a>
                    <span class="pill pill-{{ $health }}">{{ \App\Monitoring\StatusView::label($health) }}</span>
                </p>
            @endforeach
            <form method="POST" action="{{ route('deployments.service', $app) }}">
                @csrf @method('PUT')
                <div class="field">
                    <label for="service_id">Linked service</label>
                    <select id="service_id" name="service_id">
                        <option value="">none</option>
                        @foreach ($services as $option)
                            <option value="{{ $option->id }}" @selected($app->services->contains('id', $option->id))>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn" type="submit">Save link</button>
            </form>
        </section>

        <section class="formcard">
            <h2>How it deploys</h2>
            <p class="sub">Changing the branch puts the app back into manual mode. An app that deploys LabMan itself is best left manual.</p>
            <form method="POST" action="{{ route('deployments.update', $app) }}">
                @csrf @method('PUT')
                <div class="field">
                    <label for="mode">Mode</label>
                    <select id="mode" name="mode">
                        <option value="manual" @selected($app->mode === 'manual')>Manual: wait for me</option>
                        <option value="auto" @selected($app->mode === 'auto')>Automatic: deploy new commits</option>
                    </select>
                </div>
                <div class="field">
                    <label for="branch">Branch</label>
                    <input id="branch" type="text" name="branch" value="{{ $app->branch }}">
                </div>
                @if ($app->mode !== 'auto' && $app->behind())
                    <label class="check"><input type="checkbox" name="confirm" value="1"> If I turn automatic on, deploy the newest commit now</label>
                @endif
                <button class="btn" type="submit">Save</button>
            </form>
        </section>
    </div>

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

    <form class="danger-zone" method="POST" action="{{ route('deployments.destroy', $app) }}">@csrf @method('DELETE')
        <button class="btn-danger" type="submit" data-confirm="Stop tracking {{ $app->name }}? Its history in LabMan is removed. Coolify is not changed.">Stop tracking</button>
    </form>
@endsection
