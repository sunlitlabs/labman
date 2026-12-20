@extends('layouts.admin')

@section('title', 'Server users')

@section('admin')
    <x-page-head title="Server users">
        Who has an account where. <strong>1. Scan</strong> to see what is really on the servers. <strong>2. Tick</strong> who should be where and save.
        <strong>3. Preview</strong>, then apply. Nothing on a server changes before you apply, and LabMan never deletes an account.
        <x-slot:actions><a class="btn btn-primary" href="{{ route('machine-users.create') }}">Add user</a></x-slot:actions>
    </x-page-head>

    @unless ($hasKey)
        <div class="notice">LabMan has no SSH key yet, so it cannot reach the servers. <a href="{{ route('machines.access') }}">Make one</a> first.</div>
    @endunless

    <div x-unsaved data-scan-root data-token="{{ csrf_token() }}">
        <div class="toolbar">
            <button class="btn" type="button" data-scan-start="picked" @disabled(! $hasKey)>Scan ticked servers</button>
            <button class="btn" type="button" data-scan-start="all" @disabled(! $hasKey)>Scan all</button>
            <button class="btn btn-primary" type="submit" data-unsaved-confirm form="preview" @disabled(! $hasKey)>Preview changes on ticked</button>
            <button class="btn" type="submit" data-unsaved-confirm form="preview" name="everything" value="1" @disabled(! $hasKey)>Preview all</button>
            @if ($last) <a href="{{ route('runs.show', $last) }}" class="muted">Last run #{{ $last->id }}</a> @endif
        </div>
        <p data-scan-summary role="status" aria-live="polite"></p>
        <form id="preview" method="POST" action="{{ route('machine-users.preview') }}">@csrf</form>

        @if ($servers->isEmpty())
            <div class="card empty">Add a server first, under Servers.</div>
        @else
            <div class="matrix-wrap">
                <table class="matrix">
                    <thead data-unsaved-ignore>
                        <tr>
                            <th><label class="check"><input type="checkbox" data-pick-all checked> All servers</label></th>
                            @foreach ($servers as $s)
                                @php($st = $states[$s->id])
                                @php($scan = $scans[$s->id])
                                <th>
                                    <label class="check"><input type="checkbox" form="preview" name="servers[]" value="{{ $s->id }}" checked data-pick data-name="{{ $s->name }}" data-scan-url="{{ route('machine-users.scan', $s) }}"> <a href="{{ route('machine-users.machine', $s) }}">{{ $s->name }}</a></label>
                                    @if ($st['state'] === 'current') <span class="pill pill-up">up to date</span>
                                    @elseif ($st['state'] === 'failed') <span class="pill pill-degraded">not up to date</span> <span class="scan-state muted">last attempt failed {{ $st['at']?->diffForHumans() }}</span>
                                    @elseif ($st['state'] === 'pending') <span class="pill pill-degraded">changes to apply</span>
                                    @endif
                                    <span class="scan-state muted">{{ $scan && $scan['error'] ? 'last scan failed' : '' }}{{ $scan && ! $scan['error'] ? 'scanned '.\Illuminate\Support\Carbon::createFromTimestamp($scan['at'])->diffForHumans() : '' }}{{ $scan ? '' : 'never scanned' }}</span>
                                    @if ($scan && $scan['error']) <span class="scan-state warn">{{ $scan['error'] }}</span> @endif
                                    <span class="scan-state" data-scan-state="{{ $s->id }}"></span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $u)
                            <tr>
                                <td>
                                    <strong class="mono">{{ $u->username }}</strong>
                                    @if (! $u->enabled) <span class="pill pill-degraded">disabled</span> @endif
                                    @if ($u->sudo) <span class="pill pill-unknown">sudo</span> @endif
                                    <span class="cell-note muted">{{ $u->keys->count() }} key(s)</span>
                                    <div class="cell-actions">
                                        <a class="btn" href="{{ route('machine-users.edit', $u) }}">Edit</a>
                                        <button type="submit" data-unsaved-confirm form="forget-{{ $u->id }}" data-confirm="Stop managing {{ $u->username }}? Its accounts stay on the servers exactly as they are.">Stop managing</button>
                                    </div>
                                </td>
                                @foreach ($servers as $s)
                                    @php($a = $found[$s->id][$u->username] ?? null)
                                    @php($on = \App\Machine\UserSync::isAssigned($u, $s))
                                    @php($deployed = $u->hosts->where('server_id', $s->id)->where('state', 'active')->isNotEmpty())
                                    <td>
                                        <label class="check"><input type="checkbox" form="assign" name="cells[{{ $u->id }}][{{ $s->id }}]" value="1" @checked($on) aria-label="{{ $u->username }} on {{ $s->name }}"> here</label>
                                        <span class="cell-note muted">
                                            @if ($a) on the machine{{ $a['locked'] ? ', disabled' : '' }} · {{ $a['keys'] }} key(s)
                                            @elseif ($scans[$s->id] && (! $scans[$s->id]['error'] || $scans[$s->id]['accounts'] !== [])) not on the server
                                            @elseif ($deployed) put there by LabMan
                                            @endif
                                        </span>
                                        @if (! $on && $deployed) <span class="cell-note">will be taken back</span> @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach

                        @foreach ($others as $name)
                            <tr>
                                <td><strong class="mono">{{ $name }}</strong> <span class="cell-note muted">not managed by LabMan</span></td>
                                @foreach ($servers as $s)
                                    @php($a = $found[$s->id][$name] ?? null)
                                    <td>
                                        @if ($a === null)
                                            <span class="muted">—</span>
                                        @elseif ($name === $self[$s->id])
                                            <span class="muted">LabMan logs in as this</span>
                                        @else
                                            <span class="muted">{{ $a['sudo'] !== 'no' ? 'sudo · ' : '' }}{{ $a['keys'] }} key(s){{ $a['locked'] ? ' · disabled' : '' }}</span>
                                            @if (isset($removals[$s->id][$name]))
                                                <span class="cell-note"><span class="pill pill-degraded">access to be removed</span></span>
                                                <div class="cell-actions"><button type="submit" data-unsaved-confirm form="keep-{{ $removals[$s->id][$name]->id }}">Keep</button></div>
                                            @else
                                                <div class="cell-actions">
                                                    <button type="submit" data-unsaved-confirm form="adopt-{{ $s->id }}" name="username" value="{{ $name }}">Add to LabMan</button>
                                                    @unless ($a['locked']) <button class="btn-danger" type="submit" data-unsaved-confirm form="remove-{{ $s->id }}" name="accounts[]" value="{{ $name }}">Remove access</button> @endunless
                                                </div>
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($users->isEmpty() && $others->isEmpty())
                <p class="muted">No users yet. Scan the servers to find the accounts they have, or add one.</p>
            @endif

            <form id="assign" method="POST" action="{{ route('machine-users.assign') }}">
                @csrf
                @foreach ($users as $u) <input type="hidden" name="users[]" value="{{ $u->id }}"> @endforeach
                @foreach ($servers as $s) <input type="hidden" name="machines[]" value="{{ $s->id }}"> @endforeach
                @if ($users->isNotEmpty()) <button class="btn btn-primary" type="submit">Save who is where</button> @endif
            </form>

            @foreach ($users as $u)
                <form id="forget-{{ $u->id }}" method="POST" action="{{ route('machine-users.forget', $u) }}">@csrf</form>
            @endforeach
            @foreach ($servers as $s)
                <form id="adopt-{{ $s->id }}" method="POST" action="{{ route('machine-users.adopt', $s) }}">@csrf</form>
                <form id="remove-{{ $s->id }}" method="POST" action="{{ route('machine-users.removals.store', $s) }}">@csrf</form>
                @foreach ($removals[$s->id] ?? [] as $r)
                    <form id="keep-{{ $r->id }}" method="POST" action="{{ route('machine-users.removals.destroy', $r) }}">@csrf @method('DELETE')</form>
                @endforeach
            @endforeach
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/scan.js') }}" defer></script>
@endpush
