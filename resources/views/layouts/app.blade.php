<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@hasSection('title'){{ trim($__env->yieldContent('title')) }} · @endif{{ \App\Support\Settings::title() }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="manifest" href="{{ route('manifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('app-icons/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#141b2d">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ \App\Support\Settings::title() }}">
    <link rel="stylesheet" href="{{ asset('css/labman.css') }}">
    <script src="{{ asset('js/labman.js') }}" defer></script>
    @stack('scripts')
</head>
@php($sections = request()->is('setup') || \App\Node\Mode::isNode() ? [] : \App\Support\Nav::menu(auth()->user()))
<body class="{{ $sections ? 'has-nav' : '' }}" @yield('body_attrs')>
<header class="top">
    <div class="top-inner">
        <a class="brand" href="{{ url('/') }}"><img class="brand-mark" src="{{ asset('favicon.svg') }}" alt="" width="26" height="26">{{ \App\Support\Settings::title() }}</a>
        @unless (request()->is('setup') || \App\Node\Mode::isNode())
        <nav class="nav" aria-label="Main">
            @foreach ($sections as $section)
                <a href="{{ route($section['route']) }}" @if(request()->routeIs($section['match'])) aria-current="page" @endif class="nav-{{ $section['key'] }}">{{ $section['title'] }}@if (($count = collect($section['items'])->sum('badge')) > 0)<span class="nav-count" title="{{ $count }} waiting">{{ $count }}</span>@endif</a>
            @endforeach
        </nav>
        <div class="who">
            @auth
                <a class="who-name" href="{{ route('account') }}" title="Your settings"><i class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</i><span>{{ auth()->user()->name }}@if(auth()->user()->isAdmin()) <small class="muted">admin</small>@endif</span></a>
                @unless (auth()->user()->isAdmin())
                    @if (app(\Sunlit\Foundation\Invitations\Invitations::class)->mayInvite(auth()->user()))
                        <a href="{{ route('foundation.invitations') }}">Invite</a>
                    @endif
                @endunless
                @if (\Sunlit\Foundation\Mcp\McpOAuth::allows(auth()->user()))
                    <a href="{{ route('ai.index') }}">AI access</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            @else
                <a href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
        @endunless
    </div>
</header>

<main>
    {{-- Section pages place these themselves, under their tabs. --}}
    @unless (View::hasSection('admin'))
        @include('partials.messages')
        @include('partials.crumbs', ['crumbs' => \App\Support\Nav::crumbs(auth()->user())])
    @endunless

    @yield('content')
</main>
@stack('dialogs')

@include('partials.unsaved-changes')
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
{{-- Shows times in the viewer's zone and keeps "5 minutes ago" current. After the content, on purpose. --}}
<x-foundation::time-script :nonce="$cspNonce ?? null" />
</body>
</html>
