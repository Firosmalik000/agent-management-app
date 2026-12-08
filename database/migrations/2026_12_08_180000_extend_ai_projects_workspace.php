<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_projects', function (Blueprint $table) {
            $table->string('project_type', 32)->default('general')->after('name');
            $table->uuid('device_id')->nullable()->after('instructions');
            $table->string('workspace_path', 1024)->nullable()->after('device_id');
            $table->json('workspace_summary')->nullable()->after('workspace_path');
            $table->index(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_projects', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'device_id']);
            $table->dropColumn(['project_type', 'device_id', 'workspace_path', 'workspace_summary']);
        });
    }
};
