@extends('layouts.admin')

@section('title', 'SSH access')

@section('form', '1')

@section('admin')
    <h1>SSH access</h1>
    <p class="muted">How LabMan logs in to your servers: its own key, the account it uses, and a check that every server can be reached. Scripts, server users and the SSH check all use this.</p>

    @if ($errors->has('scripts'))
        <div class="errors" role="alert"><ul><li>{{ $errors->first('scripts') }}</li></ul></div>
    @endif

    <div class="card">
        <h2>LabMan's SSH key</h2>
        @if ($publicKey)
            <p class="muted">Add this public key to the <code>authorized_keys</code> of the account LabMan logs in as on each server (the server's run user, or the default run user below; not the Copy SSH user).</p>
            <pre class="taskout" style="white-space: pre-wrap; word-break: break-all;">{{ $publicKey }}</pre>
            <p class="hint">Fingerprint {{ $fingerprint }}. The private key is stored encrypted and never shown. New servers are trusted on first contact; a server whose host key changes is refused.</p>
            <form method="POST" action="{{ route('scripts.key') }}" class="actions">
                @csrf
                <label class="check"><input type="checkbox" name="replace" value="1"> Replace it with a new key (every server then needs the new public key)</label>
                <button class="btn" type="submit">Make a new key</button>
            </form>
        @else
            <p class="muted">LabMan needs its own SSH key to reach your servers. It makes one, keeps the private half encrypted, and shows you the public half to install.</p>
            <form method="POST" action="{{ route('scripts.key') }}">@csrf <button class="btn btn-primary" type="submit">Make the key</button></form>
        @endif
    </div>

    <div class="card" id="ssh-check" data-token="{{ csrf_token() }}">
        <h2>Can LabMan reach your servers?</h2>
        <p class="muted">Logs in to each server with the key above, says who it connected as and whether passwordless sudo works. It changes nothing and is not recorded as a run. The servers are checked one after another once you press the button; a server that does not answer takes up to 10 seconds.</p>
        <div class="actions"><button class="btn" type="button" data-check-all @disabled(! $publicKey)>Check SSH access to all servers</button> <span class="muted" data-check-summary></span></div>
        @foreach ($servers as $s)
            <div class="plan-item" data-check-url="{{ route('scripts.check.one', $s) }}">
                <strong>{{ $s->name }}</strong> <span class="muted" data-state>Not checked</span>
                <div class="muted" data-detail></div>
            </div>
        @endforeach
    </div>

@push('scripts')
    <script src="{{ asset('js/sshcheck.js') }}" defer></script>
@endpush

        <form method="POST" action="{{ route('settings.update') }}" x-data x-unsaved>
        @csrf @method('PUT')
        <input type="hidden" name="section" value="ssh">

        <div class="formcard" id="run-user">
            <h2>The account LabMan logs in as</h2>
            <p class="sub">Scripts and server-user changes run as this account, with sudo. It needs LabMan's public key in its <code>authorized_keys</code> and passwordless sudo. A server can use a different one in its own settings. This is separate from the Copy SSH user below.</p>
            <div class="field">
                <label for="run_user">Default run user</label>
                <input id="run_user" name="run_user" type="text" maxlength="32" autocomplete="off" value="{{ old('run_user', $values['run_user'] ?? '') }}">
            </div>
        </div>

        <div class="formcard" id="copy-ssh">
            <h2>Copy SSH button</h2>
            <p class="sub">What the Servers page copies when you click a server: <code>ssh [-p port] [user@]host</code>. It is for you at a terminal and has nothing to do with LabMan's own logins.</p>
            <div class="grid2">
                <div class="field">
                    <label for="ssh_user">Default user <span class="hint">optional; a server can override it</span></label>
                    <input id="ssh_user" name="ssh_user" type="text" maxlength="32" autocomplete="off" value="{{ old('ssh_user', $values['ssh_user']) }}">
                </div>
                <div class="field">
                    <label for="ssh_target">Connect to the server's</label>
                    <select id="ssh_target" name="ssh_target">
                        <option value="address" @selected(old('ssh_target', $values['ssh_target']) === 'address')>address</option>
                        <option value="domain" @selected(old('ssh_target', $values['ssh_target']) === 'domain')>domain (when it has one)</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="savebar"><button class="primary" type="submit">Save</button></div>
    </form>
@endsection
