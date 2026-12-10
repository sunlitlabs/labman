{{-- The scripts, the ones that cannot be used, and recent runs. --}}
    <h2>Scripts</h2>
    @if ($catalog['scripts'] === [] && $catalog['problems'] === [])
        <div class="card empty">{{ $repo ? 'No scripts yet. Pull the repository, or check that it has a scripts/ folder.' : 'Connect the repository to see its scripts here.' }}</div>
    @endif

    @if ($carryLabels !== [])
        <div class="notice">
            <strong>Aimed at:</strong> {{ implode(', ', $carryLabels) }}. Choose a script to run on {{ count($carryLabels) === 1 ? 'it' : 'them' }}; you can still change the targets and review the run first.
            <a href="{{ route('scripts.index') }}">Clear</a>
        </div>
    @endif

    @foreach ($byCategory as $category => $list)
        <h3>{{ $category }}</h3>
        <div class="rows">
            @foreach ($list as $s)
                <div class="plan-item">
                    <div class="plan-head">
                        <div>
                            <strong>{{ $s->name }}</strong> <span class="mono muted">{{ $s->key }}</span>
                            @unless ($s->changes) <span class="pill pill-up" title="Only reads">read-only</span> @endunless
                            @if ($s->sudo) <span class="pill pill-unknown" title="Runs through sudo">sudo</span> @endif
                            <div class="muted">{{ $s->description }}</div>
                        </div>
                        <div class="actions"><a class="btn btn-primary" href="{{ route('scripts.run', ['key' => $s->key] + $carry) }}">Run…</a></div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    @if ($catalog['problems'])
        <h3>Not usable</h3>
        <div class="rows">
            @foreach ($catalog['problems'] as $key => $why)
                <div class="plan-item"><strong class="mono">{{ $key }}</strong> <span class="warn">{{ $why }}</span></div>
            @endforeach
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <h2>Recent runs</h2>
        @include('scripts.runs-table', ['runs' => $recent])
        <p><a href="{{ route('runs.index') }}">All runs</a></p>
    @endif
