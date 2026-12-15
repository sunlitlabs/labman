@extends('layouts.admin')

@section('title', 'Deployments')

@section('admin')
    <h1>Deployments</h1>
    <p class="muted">Push to GitHub, and LabMan tells Coolify to deploy. <strong>Automatic</strong> apps deploy new commits by themselves; <strong>manual</strong> apps wait for you.</p>

    @if ($errors->has('deploy'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('deploy') }}</li></ul></div>
    @endif

    @unless ($connected)
        <div class="card empty">Coolify is not connected yet. <a href="{{ route('coolify.connection') }}">Connect it</a>.</div>
    @else
        <div class="toolbar"><a class="btn btn-primary" href="{{ route('deployments.create') }}">Track apps</a></div>
    @endunless

    @if ($apps->isNotEmpty())
        <table class="plain">
            <thead><tr><th>App</th><th>Service</th><th>State</th><th>Deployed</th><th>Newest</th><th>Mode</th></tr></thead>
            <tbody>
                @foreach ($apps as $a)
                    @php($badge = $a->badge())
                    <tr>
                        <td><a href="{{ route('deployments.show', $a) }}"><strong>{{ $a->name }}</strong></a><br><span class="muted mono">{{ $a->repository }}@ {{ $a->branch }}</span></td>
                        <td data-label="Service">
                            @forelse ($a->services as $service)
                                <a href="{{ route('services.edit', $service) }}">{{ $service->name }}</a>
                            @empty
                                <a class="muted" href="{{ route('deployments.show', $a) }}#service">not linked</a>
                            @endforelse
                        </td>
                        <td data-label="State">
                            <span class="depchip depchip-{{ $badge['tone'] }}" data-deploy="{{ $a->id }}" data-feed="{{ route('deployments.status') }}">{{ $badge['text'] }}</span>
                            @include('partials.deploy-script')
                            @if ($a->error) <br><span class="muted">{{ $a->error }}</span> @endif
                        </td>
                        <td class="mono" data-label="Deployed">{{ $a->deployed_commit ? substr($a->deployed_commit, 0, 7) : '—' }}</td>
                        <td class="mono" data-label="Newest">{{ $a->latest_commit ? substr($a->latest_commit, 0, 7) : '—' }}<br><span class="muted">{{ $a->latest_message }}</span></td>
                        <td data-label="Mode">{{ $a->mode === 'auto' ? 'automatic' : 'manual' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
