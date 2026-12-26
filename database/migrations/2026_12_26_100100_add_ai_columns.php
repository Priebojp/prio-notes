<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // Who does the task: 'me' or 'ai' (Claude Code through the local runner)
            $table->string('assignee', 10)->default('me')->after('notes');
            $table->foreignId('note_id')->nullable()->after('meeting_id')->constrained()->nullOnDelete();
        });

        Schema::table('projects', function (Blueprint $table) {
            // Folder of the git repository on the machine where the runner works
            $table->string('repo_path')->nullable()->after('name');
        });

        Schema::table('meetings', function (Blueprint $table) {
            // Notes or transcript pasted from Google Meet
            $table->longText('source_text')->nullable()->after('speakers');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', fn (Blueprint $table) => $table->dropColumn('source_text'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('repo_path'));
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('note_id');
            $table->dropColumn('assignee');
        });
    }
};
