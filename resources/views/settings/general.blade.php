@extends('layouts.admin')

@section('title', 'General settings')

@php($admin = auth()->user()?->isAdmin())

@section('form', '1')

@section('admin')
    <h1>General</h1>
    <p class="muted">
        @if ($admin) The basics: how LabMan is named, whether it shows icons, and how often it checks health. The settings for logging in to servers are under <a href="{{ route('machines.access') }}">Servers &gt; SSH access</a>.
        @else You can view these settings but only administrators can change them. @endif
    </p>

    <form method="POST" action="{{ route('settings.update') }}" x-data x-unsaved>
        @csrf @method('PUT')
        <input type="hidden" name="section" value="general">

        <fieldset @disabled(! $admin) class="plain">
            <div class="formcard">
                <h2>Site</h2>
                <p class="sub">Shown in the header and the browser tab.</p>
                <div class="field">
                    <label for="title">Site title</label>
                    <input id="title" name="title" type="text" maxlength="60" required value="{{ old('title', $values['title']) }}">
                </div>
            </div>

            <div class="formcard">
                <h2>Health checks</h2>
                <p class="sub">The monitor checks every server and service on this schedule. A host that does not answer within the timeout counts as down.</p>
                <div class="grid2">
                    <div class="field">
                        <label for="check_interval">Check every <span class="hint">seconds, minimum 5</span></label>
                        <input id="check_interval" name="check_interval" type="number" step="any" min="5" required value="{{ old('check_interval', $values['check_interval']) }}">
                    </div>
                    <div class="field">
                        <label for="timeout">Give up after <span class="hint">seconds, 0.5 to 60</span></label>
                        <input id="timeout" name="timeout" type="number" step="any" min="0.5" max="60" required value="{{ old('timeout', $values['timeout']) }}">
                    </div>
                </div>
            </div>

            <div class="formcard">
                <h2>Icons</h2>
                <p class="sub">Show an icon next to each service and server, matched from its name. Icons come from the public <a href="https://github.com/homarr-labs/dashboard-icons" rel="noopener noreferrer">Dashboard Icons</a> library (Apache-2.0; the logos belong to their respective owners). LabMan fetches each one once through its own server and caches it, so your browser never contacts anyone else. Switch this off to stop all fetching.</p>
                <label class="check">
                    <input type="hidden" name="icons" value="0">
                    <input type="checkbox" name="icons" value="1" @checked((bool) old('icons', $values['icons']))>
                    Show icons
                </label>
            </div>
        </fieldset>

        @if ($admin)
            <div class="savebar"><button class="primary" type="submit">Save settings</button></div>
        @endif
    </form>
@endsection
