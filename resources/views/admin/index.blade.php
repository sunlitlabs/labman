@extends('layouts.admin')

@section('title', 'Overview')

@section('admin')
    <h1>Overview</h1>
    <p class="muted">{{ $admin ? 'How this LabMan is set up.' : 'You can view these settings; only administrators can change them.' }}</p>

    @if ($pending > 0)
        <a class="alertcard" href="{{ route('users.index') }}">
            <strong>{{ $pending }} {{ \Illuminate\Support\Str::plural('account', $pending) }} waiting for approval</strong>
            <span>Review and approve</span>
        </a>
    @endif

    <div class="cards">
        @foreach ($items as $item)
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
@endsection
