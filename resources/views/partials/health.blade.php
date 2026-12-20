{{-- Server-rendered health cells; labman.js re-renders the same markup from /status. --}}
@php($st = \App\Monitoring\StatusView::of($item))
<div class="cell state">
    <span data-pill class="pill pill-{{ $st['state'] }}{{ $st['stale'] ? ' is-stale' : '' }}"
          title="{{ \App\Monitoring\StatusView::checkedTitle($st['checked_at']) }}">{{ \App\Monitoring\StatusView::label($st['state']) }}{{ $st['stale'] && $st['state'] !== 'off' ? ' (stale)' : '' }}</span>
</div>
