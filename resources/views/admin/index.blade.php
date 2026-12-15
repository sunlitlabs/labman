@extends('layouts.admin')

@section('title', 'Overview')

@section('admin')
    <h1>Overview</h1>
    <p class="muted">{{ $admin ? 'Every page that sets LabMan up, grouped as in the menu: Servers, Network, Deployments and Settings.' : 'You can view these settings; only administrators can change them.' }}</p>

    @if ($pending > 0)
        <a class="alertcard" href="{{ route('users.index') }}">
            <strong>{{ $pending }} {{ \Illuminate\Support\Str::plural('account', $pending) }} waiting for approval</strong>
            <span>Review and approve</span>
        </a>
    @endif

    <div class="stats">
        <div><strong>{{ $counts['services'] }}</strong><span>services</span></div>
        <div><strong>{{ $counts['servers'] }}</strong><span>servers</span></div>
        @if ($counts['users'] !== null) <div><strong>{{ $counts['users'] }}</strong><span>users</span></div> @endif
    </div>

    @foreach ($groups as $group)
        <h2>{{ $group['title'] }}</h2>
        <div class="cards">
            @foreach ($group['items'] as $item)
                <a class="acard" href="{{ route($item['route']) }}">
                    <h3>
                        {{ $item['label'] }}
                        @if ($item['status'] !== null)
                            <span class="statuschip {{ $item['status'] ? 'on' : 'off' }}">{{ $item['status'] ? 'connected' : 'not set up' }}</span>
                        @endif
                    </h3>
                    <p>{{ $item['detail'] ?: $item['hint'] }}</p>
                </a>
            @endforeach
        </div>
    @endforeach
@endsection
