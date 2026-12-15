{{--
    The frame of every page that belongs to a section (Servers, Network, Deployments, Settings): a tab strip with the section's
    pages. Pages extend this and fill the "admin" section.
    Optional: @section('focus', '1') hides the tabs for wide, step-by-step pages (compare, review, run)
    and shows a breadcrumb instead: @section('crumb', 'Proxies'), @section('crumb_url', route(...)).
--}}
@extends('layouts.app')

@section('content')
    @php
        $focus = View::hasSection('focus');
        $section = \App\Support\Nav::current(auth()->user());
    @endphp
    <div class="admin {{ $focus ? 'admin-focus' : '' }}">
        @if ($section && ! $focus && count($section['items']) > 0)
            <nav class="subnav" aria-label="{{ $section['title'] }}">
                @foreach ($section['items'] as $item)
                    @php($active = request()->routeIs($item['match']))
                    <a href="{{ route($item['route']) }}" class="subnav-item @if($active) is-active @endif" @if($active) aria-current="page" @endif title="{{ $item['hint'] }}">
                        <span>{{ $item['label'] }}</span>
                        @if ($item['badge'] > 0) <span class="adminnav-badge" aria-label="{{ $item['badge'] }} waiting">{{ $item['badge'] }}</span> @endif
                        @if ($item['status'] !== null) <span class="dot {{ $item['status'] ? 'dot-on' : 'dot-off' }}" title="{{ $item['status'] ? 'Connected' : 'Not connected' }}"></span><span class="sr-only">{{ $item['status'] ? 'connected' : 'not connected' }}</span> @endif
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="admin-main">
            @if ($focus && $section)
                <nav class="crumbs" aria-label="Breadcrumb">
                    <a href="{{ route($section['route']) }}">{{ $section['title'] }}</a>
                    @hasSection('crumb') <span aria-hidden="true">/</span> <a href="@yield('crumb_url')">@yield('crumb')</a> @endif
                </nav>
            @endif

            @yield('admin')
        </div>
    </div>
@endsection
