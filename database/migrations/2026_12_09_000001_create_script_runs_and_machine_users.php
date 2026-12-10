<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The audit trail: one row per run (a script from the scripts repository, or a machine-users sync).
        // A run keeps the exact script text it ran, so history stays true after the repository moves on.
        Schema::create('script_runs', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12)->default('script');        // script | users
            $t->string('script_key', 64)->nullable()->index();
            $t->string('script_name', 200);
            $t->string('script_commit', 64)->nullable();       // the scripts repository commit it came from
            $t->string('script_sha', 64)->nullable();          // sha256 of the text that ran
            $t->longText('script_body')->nullable();
            $t->json('options')->nullable();                   // shell, sudo, run_as, timeout, ...
            $t->json('params')->nullable();                    // the validated values the run was given
            $t->string('status', 12)->default('queued')->index(); // queued | running | success | error | stopped
            $t->boolean('dry_run')->default(false);
            $t->string('target_label', 300)->default('');
            $t->string('note', 200)->nullable();
            $t->string('actor', 150);                          // a user's name, or "MCP (token name)"
            $t->string('source', 8)->default('ui');            // ui | mcp | service
            $t->unsignedBigInteger('preview_run_id')->nullable();
            $t->boolean('stop_requested')->default(false);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('script_run_hosts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('script_run_id')->constrained('script_runs')->cascadeOnDelete();
            $t->unsignedBigInteger('server_id')->nullable()->index();   // kept after the server is deleted, by name
            $t->string('host_name', 200);
            $t->string('address', 255);
            $t->unsignedInteger('position')->default(0);
            $t->string('status', 12)->default('queued');      // queued | running | success | error | stopped | skipped
            $t->integer('exit_code')->nullable();
            $t->longText('output')->nullable();
            $t->boolean('truncated')->default(false);
            $t->longText('spec')->nullable();                 // machine-users runs: the desired state sent to this host
            $t->string('spec_hash', 64)->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        // Accounts LabMan manages on machines: who, with which keys, on which machines.
        Schema::create('machine_users', function (Blueprint $t) {
            $t->id();
            $t->string('username', 32)->unique();
            $t->string('full_name', 100)->nullable();
            $t->string('shell', 60)->default('/bin/bash');
            $t->boolean('sudo')->default(false);
            $t->boolean('enabled')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('machine_user_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('machine_user_id')->constrained('machine_users')->cascadeOnDelete();
            $t->string('label', 100)->nullable();
            $t->string('key_type', 40);
            $t->text('key_data');                             // the base64 part of the public key
            $t->string('fingerprint', 80);
            $t->timestamps();
            $t->unique(['machine_user_id', 'fingerprint']);
        });

        Schema::create('machine_user_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('machine_user_id')->constrained('machine_users')->cascadeOnDelete();
            $t->string('kind', 8);                            // all | group | server
            $t->string('value', 100)->default('');            // the group name, or the server id
            $t->unique(['machine_user_id', 'kind', 'value']);
        });

        // What LabMan has put on which machine: the only accounts it is ever allowed to take back.
        Schema::create('machine_user_hosts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('machine_user_id')->constrained('machine_users')->cascadeOnDelete();
            $t->foreignId('server_id')->constrained('servers')->cascadeOnDelete();
            $t->boolean('created_by_labman')->default(false);   // LabMan made the account (it did not exist before)
            $t->string('state', 8)->default('active');          // active | retired
            $t->string('applied_hash', 64)->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->unique(['machine_user_id', 'server_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_user_hosts');
        Schema::dropIfExists('machine_user_targets');
        Schema::dropIfExists('machine_user_keys');
        Schema::dropIfExists('machine_users');
        Schema::dropIfExists('script_run_hosts');
        Schema::dropIfExists('script_runs');
    }
};
