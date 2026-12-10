<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The account LabMan logs in as to run scripts: separate from ssh_user, which is only what Copy SSH shows.
        Schema::table('servers', function (Blueprint $table) {
            $table->string('run_user', 32)->nullable()->after('ssh_user');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('run_user');
        });
    }
};
