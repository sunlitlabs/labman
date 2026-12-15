@extends('layouts.admin')

@section('title', 'Servers')
{{-- Block form on purpose: an inline @section('x', '...') HTML-escapes its content. --}}
@section('body_attrs')data-status-url="{{ route('status') }}" data-interval="{{ \App\Support\Settings::interval() }}"@endsection

@section('admin')
    @php($runOn = $canRun)
    <x-page-head title="Servers">
        Click a server to copy its SSH command.@can('admin') <a href="{{ route('machines.access') }}#copy-ssh">Change what is copied</a>.@endcan
        <x-slot:actions>
            @can('admin')<a class="btn btn-primary" href="{{ route('servers.create') }}">Add server</a>@endcan
        </x-slot:actions>
    </x-page-head>

    @include('partials.toolbar', ['kind' => 'servers', 'summary' => $summary, 'label' => 'server'])

    @if ($servers->isEmpty())
        <div class="card empty">
            No servers yet.
            @can('admin') <a href="{{ route('servers.create') }}">Add the first one</a> or import a YAML file under Settings > Import and export.@endcan
        </div>
    @else
        @foreach ($grouped as $group => $items)
            <section class="group">
                <h2>{{ $group !== '' ? $group : 'Ungrouped' }}</h2>
                <div class="rows rows-svc">
                    <div class="row head" aria-hidden="true">
                        <div>Status</div><div>Name</div><div>Domain</div><div>Address</div><div>Checks</div><div></div>
                    </div>
                    @foreach ($items as $server)
                        @php($ssh = $server->sshCommand())
                        <article class="row clickable" tabindex="0" role="button" data-kind="servers" data-id="{{ $server->id }}"
                                 data-ssh="{{ $ssh }}" aria-label="Copy SSH command for {{ $server->name }}: {{ $ssh }}"
                                 data-filter="{{ strtolower(implode(' ', [$server->name, $server->domain, $server->address, $server->group, $server->notes])) }}">
                            @include('partials.health', ['item' => $server])
                            <div class="cell name withicon">
                                @if ($runOn)<span class="rowpick"><input type="checkbox" form="bulk-run" name="servers[]" value="{{ $server->id }}" data-pick-server aria-label="Select {{ $server->name }}"></span>@endif
                                @include('partials.icon', ['model' => $server])
                                <span class="nm">{{ $server->name }}</span>
                                @if ($server->notes)<small>{{ $server->notes }}</small>@endif
                            </div>
                            @php($names = \App\Support\Domains::namesOf($server)['local'])
                            <div class="cell domain{{ $names ? '' : ' is-empty' }}">
                                @forelse ($names as $name)<span class="dom">{{ $name }}</span>@empty — @endforelse
                            </div>
                            <div class="cell addr">
                                <a class="mono" href="{{ $server->addressUrl() }}" target="_blank" rel="noopener noreferrer" title="Open http://{{ $server->address }}">{{ $server->address }}</a>
                                <small class="mono">{{ $ssh }} <span class="ssh-hint">click to copy</span></small>
                            </div>
                            @include('partials.detail', ['item' => $server])
                            <div class="cell actions">
                                @can('admin')<a href="{{ route('servers.edit', $server) }}">Edit</a>@endcan
                                @if ($runOn)<a href="{{ route('scripts.index', ['servers' => [$server->id]]) }}" title="Run a script on {{ $server->name }}">Run</a>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p id="no-match" class="card empty" hidden>Nothing matches your filter.</p>

        @if ($runOn)
            <form id="bulk-run" method="GET" action="{{ route('scripts.index') }}" class="bulkbar" data-bulk-run hidden>
                <span data-bulk-count class="muted">0 selected</span>
                <button class="primary" type="submit">Run a script on the selected servers</button>
            </form>
        @endif
    @endif
@endsection
