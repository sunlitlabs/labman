<div class="rows">
    @foreach ($runs as $r)
        <div class="plan-item">
            <div class="plan-head">
                <div>
                    <a href="{{ route('runs.show', $r) }}"><strong>#{{ $r->id }}</strong> {{ $r->script_name }}</a>
                    @if ($r->dry_run) <span class="pill pill-unknown">dry run</span> @endif
                    <div class="muted">{{ $r->target_label }} · {{ $r->actor }} · <x-when :at="$r->created_at" />@if ($r->duration() !== null) · {{ $r->duration() }}s @endif</div>
                </div>
                <span class="pill pill-{{ \App\Models\ScriptRun::pill($r->status) }}">{{ $r->status }}</span>
            </div>
        </div>
    @endforeach
</div>
