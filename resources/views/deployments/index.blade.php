@extends('layouts.admin')

@section('title', 'Deployments')

@section('admin')
    @php
        $states = $apps->mapWithKeys(fn ($a) => [$a->id => $a->state()]);
        $waiting = $apps->filter(fn ($a) => $states[$a->id] === 'waiting' || $states[$a->id] === 'failed');
        $busy = $apps->filter(fn ($a) => $states[$a->id] === 'deploying');
        $rest = $apps->reject(fn ($a) => $waiting->contains('id', $a->id));
    @endphp

    <x-page-head title="Apps">
        Push to GitHub, and LabMan tells Coolify to deploy. <strong>Automatic</strong> apps deploy new commits by themselves; <strong>manual</strong> apps wait for you.
        <x-slot:actions>
            @if ($connected)<a class="btn btn-primary" href="{{ route('deployments.create') }}">Track apps</a>@endif
        </x-slot:actions>
    </x-page-head>

    @unless ($connected)
        <div class="card empty">Coolify is not connected yet. <a href="{{ route('coolify.connection') }}">Connect it</a>.</div>
    @endunless

    @if ($apps->isNotEmpty())
        <div class="stats app-stats">
            <div class="{{ $waiting->isNotEmpty() ? 'stat-attn' : '' }}"><strong>{{ $waiting->count() }}</strong><span>with updates</span></div>
            <div><strong>{{ $busy->count() }}</strong><span>deploying</span></div>
            <div><strong>{{ $apps->count() - $waiting->count() - $busy->count() }}</strong><span>up to date or idle</span></div>
        </div>

        @if ($waiting->isNotEmpty())
            <form method="POST" action="{{ route('deployments.update-many') }}" class="updates" id="updates">
                @csrf
                <input type="hidden" name="confirm" value="1">
                <div class="updates-bar">
                    <h2>Updates available <span class="count">{{ $waiting->count() }}</span></h2>
                    <div class="actions">
                        <label class="check"><input type="checkbox" data-tick-all> All</label>
                        <button class="btn" type="submit" data-confirm="Update the ticked apps? Coolify deploys the newest commit of each branch now.">Update ticked</button>
                        <button class="btn btn-primary" type="submit" name="all" value="1" data-confirm="Update all {{ $waiting->count() }} apps with updates? Coolify deploys the newest commit of each branch now.">Update all</button>
                    </div>
                </div>

                <div class="update-cards">
                    @foreach ($waiting as $a)
                        @php($badge = $a->badge())
                        <article class="card update-card">
                            <div class="update-head">
                                <label class="update-tick"><input type="checkbox" name="apps[]" value="{{ $a->id }}" aria-label="Tick {{ $a->name }}"></label>
                                <div class="update-title">
                                    <a href="{{ route('deployments.show', $a) }}"><strong>{{ $a->name }}</strong></a>
                                    <span class="muted mono">{{ $a->repository }} · {{ $a->branch }}</span>
                                </div>
                                <span class="depchip depchip-{{ $badge['tone'] }}" data-deploy="{{ $a->id }}" data-feed="{{ route('deployments.status') }}">{{ $badge['text'] }}</span>
                            </div>
                            <p class="update-versions mono">{{ $a->deployed_commit ? substr($a->deployed_commit, 0, 7) : 'unknown' }} <x-when class="muted" :at="$a->deployedAt()" /> <span aria-hidden="true">&rarr;</span> {{ substr($a->latest_commit, 0, 7) }}</p>
                            @if ($a->waiting_commits)
                                <ul class="commits">
                                    @foreach (array_slice($a->waiting_commits, 0, 3) as $c)
                                        <li><span class="mono">{{ substr($c['sha'], 0, 7) }}</span> {{ $c['message'] }}</li>
                                    @endforeach
                                    @if (count($a->waiting_commits) > 3)<li class="muted">and {{ count($a->waiting_commits) - 3 }} more</li>@endif
                                </ul>
                            @elseif ($a->latest_message)
                                <p class="muted">{{ $a->latest_message }}</p>
                            @endif
                            @if ($a->error)<p class="muted">{{ $a->error }}</p>@endif
                            <div class="update-foot">
                                <span class="muted">
                                    @foreach ($a->services as $service)<a href="{{ route('services.edit', $service) }}">{{ $service->name }}</a> · @endforeach{{ $a->mode === 'auto' ? 'automatic' : 'manual' }}
                                </span>
                                <button class="btn btn-small btn-primary" type="submit" name="only" value="{{ $a->id }}" data-confirm="Update {{ $a->name }}? Coolify deploys the newest commit of {{ $a->branch }} now.">Update</button>
                            </div>
                        </article>
                    @endforeach
                </div>
            </form>
        @endif

        <h2 class="section-title">{{ $waiting->isNotEmpty() ? 'Everything else' : 'All apps' }}</h2>
        <table class="plain">
            <thead><tr><th>App</th><th>Service</th><th>State</th><th>Deployed</th><th>Newest</th><th>Mode</th></tr></thead>
            <tbody>
                @foreach ($rest as $a)
                    @php($badge = $a->badge())
                    <tr>
                        <td><a href="{{ route('deployments.show', $a) }}"><strong>{{ $a->name }}</strong></a><br><span class="muted mono">{{ $a->repository }} · {{ $a->branch }}</span></td>
                        <td data-label="Service">
                            @forelse ($a->services as $service)
                                <a href="{{ route('services.edit', $service) }}">{{ $service->name }}</a>
                            @empty
                                <a class="muted" href="{{ route('deployments.show', $a) }}#service">not linked</a>
                            @endforelse
                        </td>
                        <td data-label="State">
                            <span class="depchip depchip-{{ $badge['tone'] }}" data-deploy="{{ $a->id }}" data-feed="{{ route('deployments.status') }}">{{ $badge['text'] }}</span>
                            @if ($a->error) <br><span class="muted">{{ $a->error }}</span> @endif
                        </td>
                        <td class="mono" data-label="Deployed">{{ $a->deployed_commit ? substr($a->deployed_commit, 0, 7) : '—' }}@if ($at = $a->deployedAt())<br><x-when class="muted" :at="$at" />@endif</td>
                        <td class="mono" data-label="Newest">{{ $a->latest_commit ? substr($a->latest_commit, 0, 7) : '—' }}<br><span class="muted">{{ $a->latest_message }}</span></td>
                        <td data-label="Mode">{{ $a->mode === 'auto' ? 'automatic' : 'manual' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @include('partials.deploy-script')
    @else
        @if ($connected)
            <div class="card empty">No apps tracked yet. <a href="{{ route('deployments.create') }}">Pick the Coolify apps to track</a>.</div>
        @endif
    @endif
@endsection
