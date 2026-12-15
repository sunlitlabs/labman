@if (session('status'))
    <div class="flash" role="status">{{ session('status') }}</div>
@endif
@include('partials.errors')
@can('admin')@include('partials.notices')@endcan
