@extends('layouts.admin')

@section('title', 'Run '.$script->name)

@section('focus', '1')
@section('crumb', 'Scripts')
@section('crumb_url', route('scripts.index'))

@php
    $oldServers = array_map('strval', (array) ($old['servers'] ?? []));
    $oldGroups = (array) ($old['groups'] ?? []);
    $oldParam = (array) ($old['param'] ?? []);
@endphp

@section('admin')
    <div class="wide">
        <h1>{{ $script->name }}</h1>
        <p class="muted">{{ $script->description }} <span class="mono">{{ $script->key }}</span></p>

        @if ($errors->has('scripts'))
            <div class="errors" role="alert"><ul><li>{{ $errors->first('scripts') }}</li></ul></div>
        @endif
        @unless ($hasKey)
            <div class="notice">LabMan has no SSH key yet, so nothing can run. <a href="{{ route('scripts.index') }}">Make one</a> and add its public key to your machines.</div>
        @endunless

        <form method="POST" action="{{ route('scripts.run.confirm', $script->key) }}">
            @csrf

            <div class="card">
                <h2>Where to run it</h2>
                <p class="muted">Tick the servers and groups. A group means every machine in it, including ones added later. Nothing runs without a choice.</p>

                @if (count($targets['servers']) > 8)
                    <div class="field">
                        <label for="target-filter">Find a server or group</label>
                        <input id="target-filter" type="search" autocomplete="off" placeholder="Type to filter…" data-filter-targets>
                    </div>
                @endif

                @if ($targets['groups'])
                    <div class="field">
                        <label>Groups</label>
                        <div class="pick" data-target-list>
                            @foreach ($targets['groups'] as $g)
                                <label class="check" data-target-name="{{ strtolower($g['name']) }}"><input type="checkbox" name="groups[]" value="{{ $g['name'] }}" @checked(in_array($g['name'], $oldGroups, true))> <span class="mono">{{ $g['name'] }}</span> <span class="muted">{{ $g['count'] }} server(s)</span></label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="field">
                    <label>Servers</label>
                    @if ($targets['servers'] === [])
                        <p class="muted">There are no servers yet. <a href="{{ route('servers.create') }}">Add one</a>.</p>
                    @endif
                    <div class="pick" data-target-list>
                        @foreach ($targets['servers'] as $s)
                            <label class="check" data-target-name="{{ strtolower($s['name'].' '.($s['group'] ?? '').' '.$s['address']) }}">
                                <input type="checkbox" name="servers[]" value="{{ $s['id'] }}" @checked(in_array((string) $s['id'], $oldServers, true))>
                                {{ $s['name'] }} <span class="muted mono">{{ $s['address'] }}</span>
                                @if ($s['group']) <span class="muted">{{ $s['group'] }}</span> @endif
                                @if ($s['zone']) <span class="muted">· {{ $s['zone'] }}</span> @endif
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card">
                <h2>How to run it</h2>
                @if ($script->dryRun)
                    <label class="check"><input type="checkbox" name="dry_run" value="1" @checked($old['dry_run'] ?? false)> Dry run: show what would change without changing it</label>
                @elseif ($script->changes)
                    <p class="hint">This script has no dry run: it acts for real.</p>
                @endif

                @foreach ($script->params as $p)
                    @php($value = $oldParam[$p['name']] ?? $p['default'])
                    <div class="field">
                        <label for="p-{{ $p['name'] }}">{{ $p['label'] }} <span class="hint">{{ $p['name'] }}{{ $p['required'] ? ', required' : '' }}{{ $p['help'] !== '' ? ' · '.$p['help'] : '' }}</span></label>
                        @if ($p['type'] === 'bool')
                            <input type="hidden" name="param[{{ $p['name'] }}]" value="0">
                            <label class="check"><input id="p-{{ $p['name'] }}" type="checkbox" name="param[{{ $p['name'] }}]" value="1" @checked(filter_var($value, FILTER_VALIDATE_BOOLEAN))> Yes</label>
                        @elseif ($p['type'] === 'choice')
                            <select id="p-{{ $p['name'] }}" name="param[{{ $p['name'] }}]" @required($p['required'])>
                                @unless ($p['required'])<option value="">— not set —</option>@endunless
                                @foreach ($p['choices'] as $c)<option value="{{ $c }}" @selected((string) $value === $c)>{{ $c }}</option>@endforeach
                            </select>
                        @else
                            <input id="p-{{ $p['name'] }}" name="param[{{ $p['name'] }}]" type="{{ $p['type'] === 'int' ? 'number' : 'text' }}" maxlength="500" @if ($p['type'] === 'int') step="1" @if ($p['min'] !== null) min="{{ $p['min'] }}" @endif @if ($p['max'] !== null) max="{{ $p['max'] }}" @endif @endif @required($p['required']) value="{{ $value }}">
                        @endif
                    </div>
                @endforeach

                <div class="field">
                    <label for="note">Note for the history <span class="hint">optional</span></label>
                    <input id="note" name="note" type="text" maxlength="200" value="{{ $old['note'] ?? '' }}">
                </div>
            </div>

            <div class="savebar">
                <button class="primary" type="submit" @disabled(! $hasKey)>Review the run</button>
                <a class="btn" href="{{ route('scripts.index') }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection
