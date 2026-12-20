@if (session('status'))
    <div class="flash" role="status">{{ session('status') }}</div>
@endif
{{-- The package's own forms (the time zone) report with a toast. --}}
@foreach (\Sunlit\Foundation\Support\Toast::pending() as $toast)
    <div class="flash" role="status">{{ $toast['message'] }}</div>
@endforeach
@include('partials.errors')
@can('admin')@include('partials.notices')@endcan
