<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A service's update is now a script from the scripts repository, with the values it needs.
        Schema::table('services', function (Blueprint $t) {
            $t->string('update_script', 64)->nullable();
            $t->json('update_params')->nullable();
        });

        Schema::table('services', function (Blueprint $t) {
            $t->dropColumn(['update_project', 'update_template']);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $t) {
            $t->unsignedInteger('update_project')->nullable();
            $t->unsignedInteger('update_template')->nullable();
        });

        Schema::table('services', function (Blueprint $t) {
            $t->dropColumn(['update_script', 'update_params']);
        });
    }
};
