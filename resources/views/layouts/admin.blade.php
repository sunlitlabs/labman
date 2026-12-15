{{--
    The frame of every page that belongs to a section (Servers, Network, Deployments, Settings). A section's own pages show its
    tabs; anything below them (create, edit, detail, preview) shows a breadcrumb instead, worked out from App\Support\Nav.
    Pages extend this and fill the "admin" section. @section('form', '1') keeps a page of forms to the reading width.
--}}
@extends('layouts.app')

@section('content')
    @php
        $section = \App\Support\Nav::current(auth()->user());
        $crumbs = \App\Support\Nav::crumbs(auth()->user());
    @endphp
    <div class="admin">
        @if ($section && ! $crumbs && count($section['items']) > 0)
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

        <div class="admin-main @hasSection('form') page-form @endif">
            @include('partials.messages')
            @include('partials.crumbs', ['crumbs' => $crumbs])

            @yield('admin')
        </div>
    </div>
@endsection
