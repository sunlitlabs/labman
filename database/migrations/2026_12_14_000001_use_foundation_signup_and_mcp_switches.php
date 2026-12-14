<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The sign-up mode "off" is now called "closed".
        DB::table('settings')->where('key', 'registration_mode')->where('value', 'off')->update(['value' => 'closed']);

        // MCP is now switched on Admin > AI access. An install that had it off in the environment stays off.
        if (filter_var(env('LABMAN_MCP_ENABLED', true), FILTER_VALIDATE_BOOL) === false) {
            foreach (['foundation.mcp.personal', 'foundation.mcp.system'] as $switch) {
                DB::table('settings')->updateOrInsert(['key' => $switch], ['value' => '0']);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'registration_mode')->where('value', 'closed')->update(['value' => 'off']);
    }
};
