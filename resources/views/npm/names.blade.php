@extends('layouts.admin')

@section('title', 'Names on proxy hosts')

@section('admin')
    <x-page-head title="Names on proxy hosts">
        Every proxy host in the {{ $zone->name }} zone's NPM with the names it serves. Tick a name to take it off, or type a name to add to a host.
        Nothing is changed yet: the next page shows the exact change, and only what you tick there is written. The host keeps its other names.
        <x-slot:actions>
            <a class="btn" href="{{ route('npm.proxy', $zone) }}">Back to this proxy</a>
        </x-slot:actions>
    </x-page-head>

    @if ($hosts->isEmpty())
        <div class="card empty">This proxy has no proxy hosts.</div>
    @else
        <form method="POST" action="{{ route('npm.names.review', $zp) }}" x-data x-unsaved>
            @csrf
            <div class="name-hosts">
                @foreach ($hosts as $host)
                    @php($names = array_values((array) ($host['domain_names'] ?? [])))
                    <div class="card">
                        <h2>#{{ $host['id'] }} <span class="muted">forwards to</span> <span class="mono">{{ $host['forward_scheme'] ?? 'http' }}://{{ $host['forward_host'] ?? '' }}:{{ $host['forward_port'] ?? '' }}</span></h2>
                        <ul class="name-list">
                            @foreach ($names as $name)
                                <li>
                                    <label class="check">
                                        @if (count($names) > 1)
                                            <input type="checkbox" name="remove[]" value="{{ $host['id'] }}|{{ $name }}">
                                            <span class="mono">{{ $name }}</span> <span class="muted">remove</span>
                                        @else
                                            <span class="mono">{{ $name }}</span> <span class="muted">(the only name: it stays)</span>
                                        @endif
                                    </label>
                                    @if (in_array($host['id'].'|'.mb_strtolower($name), $recorded, true))
                                        <span class="pill pill-up" title="LabMan has this name on record">on record</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="field">
                            <label for="add-{{ $host['id'] }}">Add a name</label>
                            <input id="add-{{ $host['id'] }}" type="text" name="add[{{ $host['id'] }}]" placeholder="app.example.com" autocomplete="off" maxlength="1000">
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="savebar">
                <button class="primary" type="submit">Review the change</button>
                <a data-unsaved-discard class="btn" href="{{ route('npm.proxy', $zone) }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection
