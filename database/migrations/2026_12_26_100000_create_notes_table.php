<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->longText('body')->nullable();
            // Private notes are never sent to the AI (passwords, keys, ...)
            $table->boolean('is_private')->default(false);
            $table->string('status', 20)->default('idle');
            $table->text('error')->nullable();
            // Last change of the text, to tell whether it changed since processing
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            // created_at is the "file created" stamp shown on the note
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('note_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedTinyInteger('priority')->default(3);
            // 'me' or 'ai' (see App\Enums\Assignee)
            $table->string('assignee', 10)->default('me');
            $table->string('status', 20)->default('pending');
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_suggestions');
        Schema::dropIfExists('notes');
    }
};
