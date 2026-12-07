<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('submission_key', 100);
            $table->text('objective');
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('device_id')->nullable()->constrained('ai_devices')->restrictOnDelete();
            $table->uuid('attempt_id')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'submission_key']);
            $table->index(['user_id', 'status', 'created_at']);
        });
        Schema::create('ai_task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('task_id')->constrained('ai_tasks')->cascadeOnDelete();
            $table->foreignUuid('device_id')->constrained('ai_devices')->restrictOnDelete();
            $table->uuid('attempt_id');
            $table->uuid('event_id');
            $table->string('kind', 30);
            $table->timestamp('created_at');
            $table->unique(['device_id', 'event_id']);
        });
        Schema::create('ai_task_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('task_id')->constrained('ai_tasks')->cascadeOnDelete();
            $table->uuid('attempt_id');
            $table->unsignedInteger('revision');
            $table->text('summary');
            $table->timestamp('created_at');
            $table->unique(['task_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_task_checkpoints');
        Schema::dropIfExists('ai_task_events');
        Schema::dropIfExists('ai_tasks');
        Schema::dropIfExists('ai_devices');
    }
};
