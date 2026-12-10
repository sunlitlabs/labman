<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accounts found on a machine that LabMan did not make, which an admin asked to take access away from.
        Schema::create('machine_user_removals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('server_id')->constrained('servers')->cascadeOnDelete();
            $t->string('username', 32);
            $t->string('state', 8)->default('pending');   // pending | done
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['server_id', 'username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_user_removals');
    }
};
