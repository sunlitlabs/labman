@if ($crumbs)
    <nav class="crumbs" aria-label="Breadcrumb">
        @foreach ($crumbs as [$label, $url])
            @unless ($loop->first)<span aria-hidden="true">/</span>@endunless
            <a href="{{ $url }}">{{ $label }}</a>
        @endforeach
    </nav>
@endif
