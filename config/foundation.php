<?php

/*
| LabMan's overrides of sunlitlabs/foundation defaults (the rest deep-merges from the
| package's config/foundation.php).
*/

return [

    // Until an admin exists every request goes to /setup; afterwards /setup is gone (404)
    // for good. Only the container health route is exempt.
    'setup' => [
        'except' => ['up'],
        'close_when_complete' => true,
        'cache_key' => 'labman.setup.complete',
        'site_name_key' => 'title',
        'registration' => [
            'key' => 'registration_mode',
            'modes' => ['closed', 'invite', 'approval', 'open'],
            'default' => 'approval',
        ],
    ],

    // Two MCP addresses, switched on Admin > AI access: /mcp (personal, read-only, what each person can see)
    // and /mcp/system (admins, every tool). LabMan's own API tokens come first (guard in config/auth.php);
    // Claude custom connectors sign in with OAuth.
    'mcp' => [
        'guards' => ['labman-token'],
        'defaults' => ['personal' => true, 'system' => true, 'oauth' => true],
        'system_server' => \App\Mcp\SystemMcpServer::class,
    ],

    // LabMan's settings table is plain key/value text with no timestamps.
    'settings' => [
        'encoding' => 'string',
        'timestamps' => false,
        'cache_key' => null,
    ],

    // Invitations and sign-up come from the package; the screens are LabMan's own (views/vendor/foundation).
    'invitations' => ['enabled' => true, 'inviters' => 'admins', 'guest_accounts' => false, 'home' => 'home'],

    // The UI uses no inline scripts or styles, so a strict CSP is possible. A route may
    // set a stricter policy of its own (icons do); it is never replaced.
    'headers' => [
        'csp' => "default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
    ],

];
