<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_workflows') && ! Schema::hasColumn('ai_workflows', 'mode')) {
            Schema::table('ai_workflows', function (Blueprint $table) {
                $table->string('mode', 32)->default('ai_assisted')->after('status');
                $table->timestamp('cancel_requested_at')->nullable()->after('workspace_lock_key');
                $table->text('assembled_result')->nullable()->after('summary');
            });
        }

        if (Schema::hasTable('ai_workflow_steps') && ! Schema::hasColumn('ai_workflow_steps', 'attempt_count')) {
            Schema::table('ai_workflow_steps', function (Blueprint $table) {
                $table->unsignedTinyInteger('attempt_count')->default(0)->after('status');
                $table->unsignedTinyInteger('max_attempts')->default(2)->after('attempt_count');
                $table->string('failure_class', 48)->nullable()->after('max_attempts');
                $table->string('idempotency_key', 120)->nullable()->after('failure_class');
                $table->json('checkpoint_json')->nullable()->after('evidence_json');
            });
        }

        if (! Schema::hasTable('ai_improvement_proposals')) {
            Schema::create('ai_improvement_proposals', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('target_type', 48);
                $table->string('target_ref', 120)->nullable();
                $table->string('title', 180);
                $table->text('rationale');
                $table->json('evidence_summary_json')->nullable();
                $table->json('proposed_change_json')->nullable();
                $table->unsignedInteger('policy_version')->default(1);
                $table->string('status', 32)->default('pending_approval');
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status', 'created_at'], 'ai_imp_user_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_improvement_proposals');

        if (Schema::hasTable('ai_workflow_steps') && Schema::hasColumn('ai_workflow_steps', 'attempt_count')) {
            Schema::table('ai_workflow_steps', function (Blueprint $table) {
                $table->dropColumn(['attempt_count', 'max_attempts', 'failure_class', 'idempotency_key', 'checkpoint_json']);
            });
        }

        if (Schema::hasTable('ai_workflows') && Schema::hasColumn('ai_workflows', 'mode')) {
            Schema::table('ai_workflows', function (Blueprint $table) {
                $table->dropColumn(['mode', 'cancel_requested_at', 'assembled_result']);
            });
        }
    }
};
