@extends('layouts.admin')

@section('title', 'Run #'.$run->id)

@section('body_attrs')data-task-url="{{ route('runs.status', $run) }}" data-task-total="{{ count($lines) }}" data-task-finished="{{ $run->isFinished() ? '1' : '0' }}" data-task-reload="1"@endsection

@section('focus', '1')
@section('crumb', $run->kind === 'users' ? 'Machine users' : 'Scripts')
@section('crumb_url', $run->kind === 'users' ? ($hosts->count() === 1 && $hosts->first()->server_id ? route('machine-users.machine', $hosts->first()->server_id) : route('machine-users.index')) : route('scripts.index'))

@section('admin')
    <div class="toolbar">
        <h1>Run #{{ $run->id }}: {{ $run->script_name }}</h1>
        <span id="task-status" class="pill pill-{{ \App\Models\ScriptRun::pill($run->status) }}">{{ $run->status }}</span>
        @if ($run->dry_run) <span class="pill pill-unknown">dry run</span> @endif
        @unless ($run->isFinished())
            <form method="POST" action="{{ route('runs.stop', $run) }}" id="stop-form">@csrf <button class="btn-danger" type="submit" data-confirm>Stop</button></form>
        @endunless
        <a class="btn" href="{{ route('runs.index') }}">History</a>
    </div>

    @if ($errors->has('scripts'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('scripts') }}</li></ul></div>
    @endif

    <div class="card">
        <ul class="changes">
            <li><span class="field">Who</span> {{ $run->actor }} <span class="muted">({{ $run->source }})</span></li>
            <li><span class="field">When</span> {{ $run->created_at->format('Y-m-d H:i:s') }}@if ($run->duration() !== null) · {{ $run->duration() }}s @endif</li>
            <li><span class="field">Machines</span> {{ $run->target_label }}</li>
            @if ($run->script_key)
                <li><span class="field">Script</span> <span class="mono">{{ $run->script_key }}</span> @if ($run->script_commit) at commit <span class="mono">{{ substr($run->script_commit, 0, 8) }}</span> @endif <span class="muted">(sha256 {{ substr((string) $run->script_sha, 0, 12) }})</span></li>
            @endif
            @foreach ((array) $run->params as $name => $v)
                <li><span class="field">{{ $name }}</span> <span class="mono">{{ $v }}</span></li>
            @endforeach
            @if ($run->note) <li><span class="field">Note</span> {{ $run->note }}</li> @endif
            @if ($preview) <li><span class="field">From</span> <a href="{{ route('runs.show', $preview) }}">preview #{{ $preview->id }}</a></li> @endif
        </ul>
    </div>

    @if ($run->kind === 'users' && $run->dry_run && ! $run->isFinished())
        <p class="notice">This is a preview: nothing is being changed. When it finishes, an "Apply these changes" button appears here.</p>
    @endif
    @if ($run->kind === 'users' && $run->dry_run && $run->isFinished() && $hosts->contains('status', 'error') && $hosts->contains('status', 'success'))
        <p class="notice">{{ $hosts->where('status', 'error')->pluck('host_name')->implode(', ') }} could not be previewed (see the output below). The others can still be applied; the failed ones are left alone and marked as not up to date.</p>
    @endif
    @if ($run->kind === 'users' && $run->dry_run && $run->isFinished() && $hosts->contains('status', 'success'))
        <form method="POST" action="{{ route('machine-users.apply', $run) }}" class="card actions">
            @csrf
            @if ($hosts->count() === 1 && $hosts->first()->server_id) <input type="hidden" name="server" value="{{ $hosts->first()->server_id }}"> @endif
            <p class="big">The output below is what would change. Apply exactly this?</p>
            <label class="check"><input type="checkbox" name="confirm" value="1" required> I have read it</label>
            <button class="primary" type="submit">Apply these changes</button>
        </form>
    @endif

    <table class="plain">
        <thead><tr><th>Machine</th><th>Result</th><th>Exit</th><th>Took</th></tr></thead>
        <tbody>
            @foreach ($hosts as $h)
                <tr>
                    <td>{{ $h->host_name }} <span class="muted mono">{{ $h->address }}</span></td>
                    <td><span data-host-status class="pill pill-{{ \App\Models\ScriptRun::pill($h->status) }}">{{ $h->status }}</span></td>
                    <td class="mono" data-host-exit>{{ $h->exit_code ?? '' }}</td>
                    <td class="muted">{{ $h->started_at && $h->finished_at ? $h->started_at->diffInSeconds($h->finished_at).'s' : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="muted"><span id="task-live" @if ($run->isFinished()) hidden @endif>Updating live…</span></p>
    <pre id="task-output" class="taskout">@foreach ($lines as $line){{ $line }}
@endforeach</pre>
    @if ($lines === [])
        <p id="task-empty" class="muted">{{ $run->isFinished() ? 'No output.' : 'Waiting for output…' }}</p>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/task.js') }}" defer></script>
@endpush
