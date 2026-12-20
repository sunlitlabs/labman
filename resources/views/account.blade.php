@extends('layouts.app')

@section('title', 'Your settings')

@section('content')
    <div class="wide">
        <h1>Your settings</h1>
        <p class="muted">These apply to you only.</p>

        <div class="formcard">
            <h2>Time zone</h2>
            <p class="sub">Every time in LabMan is shown in this zone.</p>
            {{-- The component takes no nonce for the script behind its search box, and does not mark the box as something
                 that loses nothing (sunlitlabs/foundation#27), so both are added to what it renders. --}}
            @php ob_start(); @endphp
            <x-foundation::timezone-setting />
            {!! str_replace(
                ['<script ', 'data-timezone-search'],
                ['<script nonce="'.e($cspNonce ?? '').'" ', 'data-timezone-search data-unsaved-ignore'],
                ob_get_clean(),
            ) !!}
        </div>
    </div>
@endsection
