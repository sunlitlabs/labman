{{-- $service with trackedApps loaded; $quiet shows only what needs a look. Administrators only. --}}
@can('admin')
    @if ($service->relationLoaded('trackedApps'))
        @foreach ($service->trackedApps as $app)
            @php($badge = $app->badge())
            @continue(($quiet ?? false) && in_array($badge['tone'], ['up', 'unknown'], true))
            <span class="depline"><a class="depchip depchip-{{ $badge['tone'] }}" href="{{ route('deployments.show', $app) }}" title="Deployment of {{ $app->name }} ({{ $app->branch }}, {{ $app->mode === 'auto' ? 'automatic' : 'manual' }})">{{ $badge['text'] }}</a></span>
        @endforeach
    @endif
@endcan
