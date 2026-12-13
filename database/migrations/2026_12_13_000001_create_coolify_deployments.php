<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Coolify applications LabMan watches and deploys.
        Schema::create('tracked_apps', function (Blueprint $t) {
            $t->id();
            $t->string('uuid', 64)->unique();                  // the Coolify application
            $t->string('name', 150);
            $t->string('repository', 200);                     // owner/name on GitHub
            $t->string('branch', 200);
            $t->string('mode', 8)->default('manual');          // auto | manual
            $t->string('deployed_commit', 64)->nullable();
            $t->string('latest_commit', 64)->nullable();
            $t->string('latest_message', 300)->nullable();
            $t->string('etag', 200)->nullable();               // for the conditional request to GitHub
            $t->unsignedInteger('waiting')->default(0);
            $t->json('waiting_commits')->nullable();
            $t->string('error', 500)->nullable();
            $t->unsignedInteger('failures')->default(0);
            $t->timestamp('next_check_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('deployments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tracked_app_id')->constrained('tracked_apps')->cascadeOnDelete();
            $t->string('commit', 64);
            $t->string('message', 300)->nullable();
            $t->string('trigger', 150);                        // auto, a user's name, MCP (token), imported
            $t->string('coolify_uuid', 64)->nullable();
            $t->string('status', 20)->default('queued');       // Coolify's words: queued, in_progress, finished, failed, cancelled-by-user, skipped
            $t->string('url', 500)->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['tracked_app_id', 'commit']);
        });

        // What was decided about a resource Coolify runs: linked to a LabMan service, or ignored.
        Schema::create('coolify_links', function (Blueprint $t) {
            $t->id();
            $t->string('uuid', 64)->unique();
            $t->string('kind', 12);                            // application | service | database
            $t->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $t->boolean('ignored')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coolify_links');
        Schema::dropIfExists('deployments');
        Schema::dropIfExists('tracked_apps');
    }
};
