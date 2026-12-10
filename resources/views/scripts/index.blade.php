@extends('layouts.admin')

@section('title', 'Scripts')

@section('admin')
    <h1>Scripts</h1>
    <p class="muted">
        LabMan runs the scripts of a git repository on your machines over SSH, after you have chosen where and reviewed the run.
        It checks the repository for new scripts whenever you use them. Every run is kept in the <a href="{{ route('runs.index') }}">history</a>:
        who ran what, with which values, where, and what it printed. Accounts and SSH keys are not scripts:
        <a href="{{ route('machine-users.index') }}">Machine users</a> manages them.
    </p>

    @if ($errors->has('scripts'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('scripts') }}</li></ul></div>
    @endif

    @unless ($publicKey)
        <div class="notice">LabMan has no SSH key yet, so it cannot log in to anything. <a href="{{ route('machines.access') }}">Make one under SSH access</a>.</div>
    @endunless

    {{-- Once it is connected you come here to run things, so the scripts come first and the repository below; before that the repository comes first. --}}
    @if ($repo)
        @include('scripts._list')

        <h2>Repository</h2>
        @include('scripts._repo')
    @else
        @include('scripts._repo')

        @include('scripts._list')
    @endif
@endsection
