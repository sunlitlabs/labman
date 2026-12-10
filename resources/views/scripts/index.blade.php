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

    <div class="card">
        <div class="toolbar">
            <div>
                <h2>Repository</h2>
                @if ($repo)
                    <span class="mono">{{ $repo['url'] }}</span> on <span class="mono">{{ $repo['branch'] }}</span>
                    @if ($status['commit']) · at <span class="mono">{{ substr($status['commit'], 0, 8) }}</span> @endif
                    @if ($status['pulled_at']) <span class="muted">· pulled {{ \Illuminate\Support\Carbon::parse($status['pulled_at'])->diffForHumans() }}</span> @endif
                @else
                    <span class="muted">Not connected yet.</span>
                @endif
            </div>
            @if ($repo)
                <div class="actions">
                    <form method="POST" action="{{ route('scripts.pull') }}">@csrf <button class="btn" type="submit">Pull now</button></form>
                    <form method="POST" action="{{ route('scripts.disconnect') }}">@csrf @method('DELETE') <button class="btn-danger" type="submit" data-confirm>Disconnect</button></form>
                </div>
            @endif
        </div>
        @if ($status['error'])
            <p class="warn">The last pull failed: {{ $status['error'] }}</p>
        @endif
    </div>

    <details @if (! $repo || $errors->has('repo_url')) open @endif>
        <summary>{{ $repo ? 'Change the repository' : 'Connect the scripts repository' }}</summary>
        <form class="formcard" method="POST" action="{{ route('scripts.connect') }}">
            @csrf
            <div class="field">
                <label for="repo_url">Repository address</label>
                <input id="repo_url" name="repo_url" type="text" required autocomplete="off" spellcheck="false" placeholder="https://github.com/your-org/labman-scripts" value="{{ old('repo_url', $repo['url'] ?? '') }}">
                @error('repo_url') <p class="warn">{{ $message }}</p> @enderror
                <p class="hint">A link to the repository or to a folder in it is fine. The scripts are in its <code>scripts/</code> folder.</p>
            </div>
            <div class="grid2 detail-grid">
                <div class="field">
                    <label for="branch">Branch</label>
                    <input id="branch" name="branch" type="text" placeholder="main" value="{{ old('branch', $repo['branch'] ?? '') }}">
                </div>
                <div class="field">
                    <label for="token">Access token <span class="hint">only for a private repository{{ ($repo['has_token'] ?? false) ? '; leave blank to keep the saved one' : '' }}</span></label>
                    <input id="token" name="token" type="password" autocomplete="new-password">
                </div>
            </div>
            <p class="hint">The token only needs to read the repository. Anyone who can push to this branch can run code on your machines through LabMan, so keep the repository private or protect the branch.</p>
            <div class="savebar"><button class="primary" type="submit">Save and pull</button></div>
        </form>
    </details>

    <div class="card">
        <h2>LabMan's SSH key</h2>
        @if ($publicKey)
            <p class="muted">Add this public key to the <code>authorized_keys</code> of the account LabMan logs in as on each machine (the server's run user, or the default run user under Settings; not the Copy SSH user).</p>
            <pre class="taskout" style="white-space: pre-wrap; word-break: break-all;">{{ $publicKey }}</pre>
            <p class="hint">Fingerprint {{ $fingerprint }}. The private key is stored encrypted and never shown. New machines are trusted on first contact; a machine whose host key changes is refused.</p>
            <form method="POST" action="{{ route('scripts.key') }}" class="actions">
                @csrf
                <label class="check"><input type="checkbox" name="replace" value="1"> Replace it with a new key (every machine then needs the new public key)</label>
                <button class="btn" type="submit">Make a new key</button>
            </form>
        @else
            <p class="muted">LabMan needs its own SSH key to reach your machines. It makes one, keeps the private half encrypted, and shows you the public half to install.</p>
            <form method="POST" action="{{ route('scripts.key') }}">@csrf <button class="btn btn-primary" type="submit">Make the key</button></form>
        @endif
    </div>

    <div class="card" id="ssh-check">
        <h2>Can LabMan reach your servers?</h2>
        <p class="muted">Logs in to each server with the key above, says who it connected as and whether passwordless sudo works. It changes nothing and is not recorded as a run. Servers that do not answer take up to 10 seconds each.</p>
        <form method="POST" action="{{ route('scripts.check') }}" class="actions">@csrf <button class="btn" type="submit" @disabled(! $publicKey)>Check SSH access to all servers</button></form>
        @if (session('ssh_check'))
            @php($checks = session('ssh_check'))
            <p><strong>{{ collect($checks)->where('ok', true)->count() }} of {{ count($checks) }}</strong> servers can be reached.</p>
            @foreach ($checks as $c)
                <div class="plan-item"><strong>{{ $c['server'] }}</strong>
                    <span class="{{ $c['ok'] ? '' : 'warn' }}">{{ $c['ok'] ? ($c['sudo'] ? 'OK' : 'OK, no sudo') : 'Cannot log in' }}</span>
                    <div class="muted">{{ $c['message'] }}</div></div>
            @endforeach
        @endif
    </div>

    <h2>Scripts</h2>
    @if ($catalog['scripts'] === [] && $catalog['problems'] === [])
        <div class="card empty">{{ $repo ? 'No scripts yet. Pull the repository, or check that it has a scripts/ folder.' : 'Connect the repository to see its scripts here.' }}</div>
    @endif

    @if ($carryLabels !== [])
        <div class="notice">
            <strong>Aimed at:</strong> {{ implode(', ', $carryLabels) }}. Choose a script to run on {{ count($carryLabels) === 1 ? 'it' : 'them' }}; you can still change the targets and review the run first.
            <a href="{{ route('scripts.index') }}">Clear</a>
        </div>
    @endif

    @foreach ($byCategory as $category => $list)
        <h3>{{ $category }}</h3>
        <div class="rows">
            @foreach ($list as $s)
                <div class="plan-item">
                    <div class="plan-head">
                        <div>
                            <strong>{{ $s->name }}</strong> <span class="mono muted">{{ $s->key }}</span>
                            @unless ($s->changes) <span class="pill pill-up" title="Only reads">read-only</span> @endunless
                            @if ($s->sudo) <span class="pill pill-unknown" title="Runs through sudo">sudo</span> @endif
                            <div class="muted">{{ $s->description }}</div>
                        </div>
                        <div class="actions"><a class="btn btn-primary" href="{{ route('scripts.run', ['key' => $s->key] + $carry) }}">Run…</a></div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    @if ($catalog['problems'])
        <h3>Not usable</h3>
        <div class="rows">
            @foreach ($catalog['problems'] as $key => $why)
                <div class="plan-item"><strong class="mono">{{ $key }}</strong> <span class="warn">{{ $why }}</span></div>
            @endforeach
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <h2>Recent runs</h2>
        @include('scripts.runs-table', ['runs' => $recent])
        <p><a href="{{ route('runs.index') }}">All runs</a></p>
    @endif
@endsection
