<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Ansible inventory sync is gone: servers and groups are organised in LabMan only.
        if (Schema::hasColumn('servers', 'inventory_host')) {
            // The column carried an index; SQLite cannot drop an indexed column until the index is gone.
            Schema::table('servers', function (Blueprint $table) {
                $table->dropIndex(['inventory_host']);
            });
            Schema::table('servers', function (Blueprint $table) {
                $table->dropColumn('inventory_host');
            });
        }
        DB::table('settings')->where('key', 'like', 'inventory.%')->delete();
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->string('inventory_host')->nullable();
        });
    }
};
