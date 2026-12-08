<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_memories')) {
            Schema::create('ai_memories', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('project_id')->nullable()->constrained('ai_projects')->nullOnDelete();
                $table->string('scope', 24)->default('global');
                $table->string('kind', 32)->default('fact');
                $table->string('title', 160);
                $table->text('content');
                $table->json('tags_json')->nullable();
                $table->unsignedTinyInteger('confidence')->default(80);
                $table->boolean('pinned')->default(false);
                $table->uuid('source_task_id')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'scope', 'pinned']);
                $table->index(['user_id', 'project_id']);
            });
        }

        if (! Schema::hasTable('ai_skills')) {
            Schema::create('ai_skills', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('slug', 120);
                $table->string('name', 160);
                $table->string('description', 500)->nullable();
                $table->string('source_ecosystem', 48);
                $table->string('source_path', 500)->nullable();
                $table->string('category', 48)->default('specialist');
                $table->text('instructions_excerpt')->nullable();
                $table->json('trigger_keywords_json')->nullable();
                $table->boolean('enabled')->default(true);
                $table->unsignedInteger('usage_count')->default(0);
                $table->unsignedInteger('success_count')->default(0);
                $table->unsignedTinyInteger('avg_quality_score')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'slug', 'source_ecosystem'], 'ai_skills_user_slug_eco_unique');
                $table->index(['user_id', 'enabled', 'category']);
            });
        }

        if (! Schema::hasTable('ai_workflows')) {
            Schema::create('ai_workflows', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
                $table->foreignUuid('project_id')->nullable()->constrained('ai_projects')->nullOnDelete();
                $table->string('title', 180);
                $table->text('objective');
                $table->string('status', 32)->default('planned');
                $table->string('planner_agent', 48)->default('hermes');
                $table->json('budget_json')->nullable();
                $table->string('workspace_lock_key', 120)->nullable();
                $table->text('summary')->nullable();
                $table->json('evaluation_json')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status', 'created_at']);
            });
        }

        if (! Schema::hasTable('ai_workflow_steps')) {
            Schema::create('ai_workflow_steps', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('workflow_id')->constrained('ai_workflows')->cascadeOnDelete();
                $table->unsignedSmallInteger('position')->default(0);
                $table->string('step_key', 80);
                $table->string('title', 180);
                $table->text('description')->nullable();
                $table->string('capability', 48)->default('text_reasoning');
                $table->string('adapter_key', 64)->default('hermes_text');
                $table->string('model_key', 120)->nullable();
                $table->json('skill_slugs_json')->nullable();
                $table->json('depends_on_json')->nullable();
                $table->string('parallel_group', 48)->nullable();
                $table->boolean('requires_workspace_write')->default(false);
                $table->boolean('requires_approval')->default(false);
                $table->string('status', 32)->default('pending');
                $table->foreignUuid('task_id')->nullable()->constrained('ai_tasks')->nullOnDelete();
                $table->json('input_artifact_ids_json')->nullable();
                $table->json('output_artifact_ids_json')->nullable();
                $table->text('result_summary')->nullable();
                $table->json('evidence_json')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->unique(['workflow_id', 'step_key']);
                $table->index(['workflow_id', 'status', 'position']);
            });
        }

        if (! Schema::hasTable('ai_skill_evaluations')) {
            Schema::create('ai_skill_evaluations', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('skill_id')->nullable()->constrained('ai_skills')->nullOnDelete();
                $table->foreignUuid('workflow_id')->nullable()->constrained('ai_workflows')->nullOnDelete();
                $table->foreignUuid('workflow_step_id')->nullable()->constrained('ai_workflow_steps')->nullOnDelete();
                $table->uuid('task_id')->nullable();
                $table->string('outcome', 24);
                $table->unsignedTinyInteger('quality_score')->default(0);
                $table->string('notes', 500)->nullable();
                $table->json('evidence_json')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'outcome', 'created_at']);
            });
        }

        if (Schema::hasTable('ai_files') && ! Schema::hasColumn('ai_files', 'artifact_type')) {
            Schema::table('ai_files', function (Blueprint $table) {
                $table->uuid('conversation_id')->nullable()->change();
                $table->foreignUuid('project_id')->nullable()->after('conversation_id')->constrained('ai_projects')->nullOnDelete();
                $table->uuid('workflow_id')->nullable()->after('project_id');
                $table->uuid('workflow_step_id')->nullable()->after('workflow_id');
                $table->uuid('task_id')->nullable()->after('workflow_step_id');
                $table->string('artifact_type', 32)->default('document')->after('kind');
                $table->string('visibility', 24)->default('synced')->after('artifact_type');
                $table->json('provenance_json')->nullable()->after('visibility');
                $table->index(['user_id', 'artifact_type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ai_files') && Schema::hasColumn('ai_files', 'artifact_type')) {
            Schema::table('ai_files', function (Blueprint $table) {
                $table->dropIndex(['user_id', 'artifact_type', 'created_at']);
                $table->dropConstrainedForeignId('project_id');
                $table->dropColumn(['workflow_id', 'workflow_step_id', 'task_id', 'artifact_type', 'visibility', 'provenance_json']);
            });
        }

        Schema::dropIfExists('ai_skill_evaluations');
        Schema::dropIfExists('ai_workflow_steps');
        Schema::dropIfExists('ai_workflows');
        Schema::dropIfExists('ai_skills');
        Schema::dropIfExists('ai_memories');
    }
};
