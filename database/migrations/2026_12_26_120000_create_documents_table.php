<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Without a project the document is general (and, with for_ai, applies to every project)
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            // Markdown
            $table->longText('body')->nullable();
            // Given to Claude Code with every task of the project
            $table->boolean('for_ai')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
