@extends('layouts.admin')

@section('title', 'Confirm run')

@section('focus', '1')
@section('crumb', 'Scripts')
@section('crumb_url', route('scripts.index'))

@section('admin')
    <div class="wide">
        <h1>Confirm the run</h1>

        <div class="card confirm">
            <p class="big">
                {{ $in['dry_run'] ? 'Dry run' : 'Run' }} <strong>{{ $script->name }}</strong> on {{ $servers->count() }} machine(s).
            </p>
            <ul class="changes">
                <li><span class="field">Script</span> <span class="mono">{{ $script->key }}</span> at repository commit <span class="mono">{{ $commit ? substr($commit, 0, 8) : 'unknown' }}</span> (sha256 <span class="mono">{{ substr($script->sha(), 0, 12) }}</span>)</li>
                <li><span class="field">Machines</span> {{ $servers->pluck('name')->implode(', ') }}</li>
                <li><span class="field">Runs as</span>
                    @if ($runAs) <span class="mono">{{ $runAs }}</span> (through sudo from the SSH user)
                    @elseif ($script->sudo) root (through sudo from the SSH user)
                    @else the SSH user of each machine @endif
                </li>
                <li><span class="field">Mode</span> {{ $in['dry_run'] ? 'Dry run: nothing is changed' : ($script->changes ? 'For real: changes will be made' : 'Read-only: it only looks') }}</li>
                @foreach ($values as $name => $v)
                    <li><span class="field">{{ $name }}</span> <span class="mono">{{ $v }}</span></li>
                @endforeach
                @if ($in['note'] !== '') <li><span class="field">Note</span> {{ $in['note'] }}</li> @endif
            </ul>
            @if (! $in['dry_run'] && $script->changes)
                <p class="warn">This makes real changes on {{ $servers->count() }} machine(s), one after the other. It is recorded in the history under your name.</p>
            @endif
        </div>

        <form method="POST" action="{{ route('scripts.run.start', $script->key) }}" class="actions">
            @csrf
            <input type="hidden" name="commit" value="{{ $commit }}">
            <input type="hidden" name="dry_run" value="{{ $in['dry_run'] ? 1 : 0 }}">
            <input type="hidden" name="note" value="{{ $in['note'] }}">
            @foreach ($in['groups'] as $g)<input type="hidden" name="groups[]" value="{{ $g }}">@endforeach
            @foreach ($servers as $s)<input type="hidden" name="servers[]" value="{{ $s->id }}">@endforeach
            @foreach ($in['param'] as $name => $v)<input type="hidden" name="param[{{ $name }}]" value="{{ $v }}">@endforeach
            <label class="check"><input type="checkbox" name="confirm" value="1" required> I have checked the machines and mode above</label>
            <button class="primary" type="submit">{{ $in['dry_run'] ? 'Dry run now' : 'Run now' }}</button>
            <a class="btn" href="{{ route('scripts.run', $script->key) }}">Back</a>
        </form>
    </div>
@endsection
