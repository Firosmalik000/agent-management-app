<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'archived_at', 'updated_at']);
        });
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->foreignUuid('conversation_id')->nullable()->constrained('ai_conversations')->restrictOnDelete();
            $table->string('hermes_session_id', 128)->nullable();
            $table->mediumText('result')->nullable()->change();
        });
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('ai_tasks')->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('role', 12);
            $table->mediumText('content')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'sequence']);
            $table->unique(['task_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn('hermes_session_id');
            // Keep widened result storage: narrowing could destroy long existing results.
        });
        Schema::dropIfExists('ai_conversations');
    }
};
