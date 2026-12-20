{{-- LabMan's own version of the package's invitations page (plain CSS, no inline code). --}}
@extends($admin ? 'layouts.admin' : 'layouts.app')

@section('title', $admin ? 'Invitations' : 'Invite someone')

@php
    $mail = ! in_array(config('mail.default'), [null, 'log', 'array'], true);
@endphp

@section($admin ? 'admin' : 'content')
    <div class="wide">
        <h1>{{ $admin ? 'Invitations' : 'Invite someone' }}</h1>
        <p class="muted">Each link makes one account.@if ($admin) Yours work whatever the sign-up setting is.@endif</p>

        <div class="formcard">
            @if ($remaining === 0)
                <p>You have used all of your invitations. Withdraw one that has not been used to free it up.</p>
            @else
                <form method="POST" action="{{ route($admin ? 'foundation.admin.invitations.store' : 'foundation.invitations.store') }}" x-data x-unsaved>
                    @csrf
                    <p class="sub">Fill in what you know, or nothing at all to just make a link you can share.@if ($remaining !== null) {{ $remaining }} left.@endif</p>
                    <div class="grid2">
                        <div class="field"><label for="name">Name <span class="hint">(optional)</span></label><input id="name" name="name" type="text" maxlength="255" autocomplete="off" value="{{ old('name') }}"></div>
                        <div class="field"><label for="email">Email <span class="hint">(optional)</span></label><input id="email" name="email" type="email" maxlength="255" autocomplete="off" value="{{ old('email') }}"></div>
                    </div>
                    @if ($mail)
                        <label class="check"><input type="checkbox" name="send_email" value="1" checked> Email them the link</label>
                    @endif
                    <div class="actions"><button class="primary" type="submit">Make invitation</button></div>
                </form>
            @endif
        </div>

        @forelse ($invitations as $invitation)
            @php
                $status = $invitation->status();
                $label = $invitation->name ?? $invitation->email ?? 'Anyone with the link';
                $words = $service->words($invitation);
                $body = rawurlencode($words.' '.$invitation->url());
            @endphp
            <div class="card">
                <p><strong>{{ $label }}</strong> <span class="tag">{{ $status }}</span></p>
                <p class="muted">
                    @if ($admin && $invitation->inviter) From {{ $invitation->inviter->name }} · @endif
                    <x-foundation::time :value="$invitation->created_at" format="date" />
                    @if ($status === 'pending' && $invitation->expires_at) · expires <x-foundation::time :value="$invitation->expires_at" format="date" /> @endif
                </p>
                @if ($status === 'pending')
                    <details @if ((int) session('foundation_invitation') === $invitation->getKey()) open @endif>
                        <summary>Share the link</summary>
                        <div class="field"><input type="text" readonly value="{{ $invitation->url() }}" class="mono" aria-label="Invitation link"></div>
                        <div class="actions">
                            <button type="button" class="btn" data-copy="{{ $invitation->url() }}">Copy link</button>
                            <a class="btn" href="mailto:{{ $invitation->email }}?subject={{ rawurlencode($words) }}&body={{ $body }}">Email it</a>
                            <a class="btn" href="sms:?&body={{ $body }}">Text it</a>
                        </div>
                    </details>
                    <form method="POST" action="{{ route($admin ? 'foundation.admin.invitations.destroy' : 'foundation.invitations.destroy', $invitation->getKey()) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn-danger" data-confirm="Withdraw this invitation? Its link stops working.">Withdraw</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="card empty">No invitations yet.</div>
        @endforelse

        @if ($invitations->hasPages())
            <div class="actions">
                @if ($invitations->previousPageUrl()) <a class="btn" href="{{ $invitations->previousPageUrl() }}">Newer</a> @endif
                @if ($invitations->nextPageUrl()) <a class="btn" href="{{ $invitations->nextPageUrl() }}">Older</a> @endif
            </div>
        @endif
    </div>
@endsection
