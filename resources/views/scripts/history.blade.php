@extends('layouts.admin')

@section('title', 'Run history')

@section('admin')
    <h1>Run history</h1>
    <p class="muted">Everything LabMan has run on your machines: scripts and machine-user changes, by whom, with which values, and what each machine printed. Runs are kept.</p>

    <form method="GET" action="{{ route('runs.index') }}" class="toolbar">
        <select name="script" class="inline-select" aria-label="Script">
            <option value="">Any script</option>
            @foreach ($keys as $k)<option value="{{ $k }}" @selected(($filters['script'] ?? '') === $k)>{{ $k }}</option>@endforeach
        </select>
        <select name="kind" class="inline-select" aria-label="Kind">
            <option value="">Scripts and users</option>
            <option value="script" @selected(($filters['kind'] ?? '') === 'script')>Scripts</option>
            <option value="users" @selected(($filters['kind'] ?? '') === 'users')>Machine users</option>
        </select>
        <select name="status" class="inline-select" aria-label="Status">
            <option value="">Any result</option>
            @foreach (['success', 'error', 'stopped', 'running', 'queued'] as $st)<option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ $st }}</option>@endforeach
        </select>
        <input type="search" name="who" placeholder="Who" value="{{ $filters['who'] ?? '' }}" aria-label="Who">
        <input type="search" name="host" placeholder="Machine" value="{{ $filters['host'] ?? '' }}" aria-label="Machine">
        <button class="btn" type="submit">Filter</button>
    </form>

    @if ($runs->isEmpty())
        <div class="card empty">Nothing has been run yet. <a href="{{ route('scripts.index') }}">Pick a script</a>.</div>
    @else
        @include('scripts.runs-table', ['runs' => $runs])
        {{ $runs->links() }}
    @endif
@endsection
