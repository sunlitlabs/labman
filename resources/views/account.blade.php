@extends('layouts.app')

@section('title', 'Your settings')

@section('content')
    <div class="wide">
        <h1>Your settings</h1>
        <p class="muted">These apply to you only.</p>

        <div class="formcard">
            <h2>Time zone</h2>
            <p class="sub">Every time in LabMan is shown in this zone.</p>
            {{-- Its search box needs an inline script the component takes no nonce for; the list works without it. --}}
            <x-foundation::timezone-setting />
        </div>
    </div>
@endsection
