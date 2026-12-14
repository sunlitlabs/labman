<div class="formcard">
    <h2>How to connect</h2>
    @if ($oauth)
        <p class="sub">In Claude: Settings, Connectors, Add custom connector, and enter one of these addresses. You sign in to LabMan and approve it.</p>
    @else
        <p class="sub">Sign-in is switched off, so clients connect with a token.</p>
    @endif
    @foreach (array_filter(['Personal' => ($personal ?? false) ? $personalUrl : null, 'System' => ($system ?? false) ? $systemUrl : null]) as $label => $url)
        <p><strong>{{ $label }}</strong></p>
        <pre class="code">{{ $url }}</pre>
        <p class="muted">Claude Code, with a token:</p>
        <pre class="code">claude mcp add --transport http {{ $label === 'System' ? 'labman-system' : 'labman' }} {{ $url }} --header "Authorization: Bearer YOUR_TOKEN"</pre>
    @endforeach
</div>
