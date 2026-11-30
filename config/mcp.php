<?php

/*
| laravel/mcp settings (the rest comes from the package's defaults).
| LABMAN_MCP_ALLOWED_ORIGINS: comma separated browser origins allowed to call /mcp, in addition to
| APP_URL and localhost. Clients that send no Origin header (CLIs, desktop apps) are not affected.
*/
return [
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('LABMAN_MCP_ALLOWED_ORIGINS', ''))))),
];
