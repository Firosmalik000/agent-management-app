<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('cancel_acknowledged_at')->nullable();
            $table->mediumText('partial_text')->nullable();
            $table->unsignedInteger('stream_revision')->default(0);
        });
        Schema::create('ai_task_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('task_id')->constrained('ai_tasks')->cascadeOnDelete();
            $table->uuid('attempt_id');
            $table->unsignedInteger('sequence');
            $table->string('kind', 30);
            $table->text('text');
            $table->timestamp('created_at');
            $table->unique(['task_id', 'attempt_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_task_updates');
        Schema::table('ai_tasks', fn (Blueprint $table) => $table->dropColumn(['cancel_requested_at', 'cancel_acknowledged_at', 'partial_text', 'stream_revision']));
    }
};
