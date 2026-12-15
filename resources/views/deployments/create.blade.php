@extends('layouts.admin')

@section('title', 'Track apps')
@section('focus', '1')
@section('crumb', 'Apps')
@section('crumb_url', route('deployments.index'))

@section('admin')
    <h1>Track apps</h1>
    <p class="muted">These Coolify applications come from a GitHub repository and are not tracked yet. LabMan notes what Coolify last deployed and deploys nothing. Each starts in manual mode.</p>

    @if ($problem)
        <div class="errors" role="alert"><ul><li>{{ $problem }}</li></ul></div>
    @elseif ($choices === [])
        <div class="card empty">Nothing left to track.</div>
    @else
        <form method="POST" action="{{ route('deployments.store') }}">
            @csrf
            <table class="plain">
                <thead><tr><th>Application</th><th>Repository</th><th>Branch</th><th>Service it deploys</th></tr></thead>
                <tbody>
                    @foreach ($choices as $c)
                        <tr>
                            <td><label class="check"><input type="checkbox" name="apps[]" value="{{ $c['uuid'] }}"> {{ $c['name'] }}</label>
                                <input type="hidden" name="name[{{ $c['uuid'] }}]" value="{{ $c['name'] }}"></td>
                            <td><input type="text" name="repository[{{ $c['uuid'] }}]" value="{{ $c['repository'] }}" aria-label="Repository of {{ $c['name'] }}"></td>
                            <td><input type="text" name="branch[{{ $c['uuid'] }}]" value="{{ $c['branch'] }}" aria-label="Branch of {{ $c['name'] }}"></td>
                            <td><select name="service[{{ $c['uuid'] }}]" aria-label="Service deployed by {{ $c['name'] }}">
                                <option value="">none</option>
                                @foreach ($services as $service)
                                    <option value="{{ $service->id }}" @selected(($matches[$c['uuid']] ?? null) === $service->id)>{{ $service->name }}</option>
                                @endforeach
                            </select></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button class="btn btn-primary" type="submit">Track the ticked apps</button>
        </form>
    @endif
@endsection
