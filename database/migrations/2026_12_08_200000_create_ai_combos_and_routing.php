<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_combos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('template_key', 60)->default('custom');
            $table->string('description', 500)->nullable();
            $table->string('strategy', 40)->default('availability');
            $table->uuid('primary_model_id')->nullable();
            $table->json('fallback_model_ids')->nullable();
            $table->uuid('account_id')->nullable();
            $table->string('reasoning_mode', 24)->default('auto');
            $table->string('reasoning_effort', 24)->nullable();
            $table->json('required_capabilities')->nullable();
            $table->string('cost_policy', 40)->default('zero_paid_fallback');
            $table->unsignedInteger('context_budget')->default(8000);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->index(['user_id', 'enabled']);
        });

        Schema::create('ai_routing_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('task_id')->nullable()->index();
            $table->uuid('conversation_id')->nullable()->index();
            $table->uuid('combo_id')->nullable();
            $table->string('selected_agent', 40);
            $table->string('selected_model_key', 120)->nullable();
            $table->string('selected_account_ref', 80)->nullable();
            $table->string('reasoning_effort', 24)->nullable();
            $table->string('strategy', 40);
            $table->boolean('requires_ai')->default(true);
            $table->string('explanation', 500);
            $table->uuid('fallback_from_task_id')->nullable();
            $table->string('outcome', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->uuid('combo_id')->nullable()->after('model_id');
            $table->string('reasoning_effort', 24)->nullable()->after('combo_id');
        });

        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->uuid('combo_id')->nullable()->after('conversation_id');
            $table->uuid('routing_decision_id')->nullable()->after('combo_id');
            $table->json('handover_checkpoint')->nullable()->after('execution_settings');
        });
    }

    public function down(): void
    {
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->dropColumn(['combo_id', 'routing_decision_id', 'handover_checkpoint']);
        });
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropColumn(['combo_id', 'reasoning_effort']);
        });
        Schema::dropIfExists('ai_routing_decisions');
        Schema::dropIfExists('ai_combos');
    }
};
