{{-- Where the scripts come from. LabMan's SSH key and the access check live on the SSH access page. --}}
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
        <form x-unsaved class="formcard" method="POST" action="{{ route('scripts.connect') }}">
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
                    <label for="credential_id">Access token <span class="hint">only for a private repository</span></label>
                    @include('partials.credential-select', ['id' => 'credential_id', 'field' => 'credential_id', 'kind' => 'any', 'current' => \App\Scripts\ScriptRepo::credentialId(), 'none' => 'No token'])
                </div>
            </div>
            <p class="hint">The token only needs to read the repository. Anyone who can push to this branch can run code on your servers through LabMan, so keep the repository private or protect the branch.</p>
            <div class="savebar"><button class="primary" type="submit">Save and pull</button></div>
        </form>
    </details>

