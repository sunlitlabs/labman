{{--
    "15 minutes ago", kept current by the package's time element. Hovering shows the exact time (its title); tapping
    or focusing shows it in the line, for phones. Only inline elements, so it may sit inside a paragraph.
--}}
@props(['at'])
@if ($at !== null && $at !== '')<span {{ $attributes->class('when') }} tabindex="0"><x-foundation::time :value="$at" format="relative" /><span class="when-exact"> (<x-foundation::time :value="$at" />)</span></span>@endif
