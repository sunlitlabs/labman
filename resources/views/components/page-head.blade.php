{{-- The top of a page: title and a short intro on the left, the page's main actions on the right. --}}
@props(['title'])
<header class="page-head">
    <div class="page-title">
        <h1>{{ $title }}{{ $badge ?? '' }}</h1>
        @if (trim($slot) !== '')<p class="muted">{{ $slot }}</p>@endif
    </div>
    @isset($actions)
        @if (trim($actions) !== '')<div class="page-actions">{{ $actions }}</div>@endif
    @endisset
</header>
