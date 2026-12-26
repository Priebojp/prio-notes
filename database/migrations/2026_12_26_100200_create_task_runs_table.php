<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            // queued, running, needs_input, done, failed (see App\Enums\RunStatus)
            $table->string('status', 20)->default('queued');
            // What the user added when asking for another run (answer, correction)
            $table->text('instruction')->nullable();

            // The runner could not start it yet (e.g. uncommitted changes in the repo)
            $table->timestamp('available_at')->nullable();
            $table->string('defer_reason')->nullable();

            $table->string('runner')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();

            // The report written by Claude Code, Markdown
            $table->longText('summary')->nullable();
            $table->longText('changes')->nullable();
            $table->longText('verification')->nullable();
            $table->longText('next_steps')->nullable();
            $table->text('question')->nullable();
            $table->boolean('deploy_ready')->nullable();
            $table->text('deploy_notes')->nullable();

            $table->string('branch')->nullable();
            $table->string('base_branch')->nullable();
            // ["abc1234 Subject", ...]
            $table->json('commits')->nullable();
            $table->string('session_id')->nullable();
            $table->text('error')->nullable();

            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_runs');
    }
};
