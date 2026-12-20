{{--
    Pick a credential from the vault, or add one without leaving the page.
    $id, $field (input name), $current (credential id or null), $kind: login (needs a user name), token, any.
    $none: the text of the "no credential" choice (omit when one is required).
--}}
<div class="credential-pick">
    <select id="{{ $id }}" name="{{ $field }}" data-credential-kind="{{ $kind }}">
        <option value="">{{ $none ?? 'Choose a credential…' }}</option>
        @foreach (\App\Models\Credential::query()->orderBy('name')->get() as $c)
            @if ($kind === 'any' || ($kind === 'login') === filled($c->username) || $c->id === (int) ($current ?? 0))
                <option value="{{ $c->id }}" @selected((int) old($field, $current ?? 0) === $c->id)>{{ $c->name }}{{ $c->username ? ' ('.$c->username.')' : '' }}</option>
            @endif
        @endforeach
    </select>
    <a class="btn" href="{{ route('vault.create') }}" data-new-credential="{{ $id }}" data-unsaved-ignore title="Add credential">+ New</a>
</div>

@once
    @push('scripts')
        <script src="{{ asset('js/vault.js') }}" defer></script>
    @endpush
    @push('dialogs')
        <dialog class="modal" id="credential-dialog" aria-labelledby="credential-dialog-title">
            <form method="POST" action="{{ route('vault.store') }}" x-data x-unsaved>
                @csrf
                <h2 id="credential-dialog-title">Add credential</h2>
                <div class="errors" role="alert" hidden></div>
                <div class="field"><label for="cred-name">Name</label><input id="cred-name" name="name" type="text" required maxlength="100"></div>
                <div class="field" data-username><label for="cred-username">User name or e-mail</label><input id="cred-username" name="username" type="text" maxlength="255" autocomplete="off"></div>
                <div class="field"><label for="cred-secret">Password or token</label><input id="cred-secret" name="secret" type="password" required maxlength="4000" autocomplete="new-password"></div>
                <div class="toolbar">
                    <button class="primary" type="submit">Save to vault</button>
                    <button type="button" data-close data-unsaved-discard>Cancel</button>
                </div>
            </form>
        </dialog>
    @endpush
@endonce
