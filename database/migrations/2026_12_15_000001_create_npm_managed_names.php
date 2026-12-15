<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names LabMan added to a proxy host that already existed, so a later preview can offer to take one off again.
        Schema::create('npm_managed_names', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('zone_id')->index();
            $table->unsignedBigInteger('host_id');
            $table->string('domain', 253);
            $table->timestamps();
            $table->unique(['zone_id', 'host_id', 'domain']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('npm_managed_names');
    }
};
