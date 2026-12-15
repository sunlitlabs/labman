{{-- $service with trackedApps loaded; $quiet shows only what needs a look. Administrators only. --}}
@can('admin')
    @if ($service->relationLoaded('trackedApps'))
        @foreach ($service->trackedApps as $app)
            @php($badge = $app->badge())
            @php($hide = ($quiet ?? false) && in_array($badge['tone'], ['up', 'unknown'], true))
            <span class="depline" @if($hide) hidden @endif><a class="depchip depchip-{{ $badge['tone'] }}" data-deploy="{{ $app->id }}" data-feed="{{ route('deployments.status') }}" @if($quiet ?? false) data-quiet @endif href="{{ route('deployments.show', $app) }}" title="Deployment of {{ $app->name }} ({{ $app->branch }}, {{ $app->mode === 'auto' ? 'automatic' : 'manual' }})">{{ $badge['text'] }}</a></span>
            @include('partials.deploy-script')
        @endforeach
    @endif
@endcan
