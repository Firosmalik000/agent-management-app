<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_accounts', function (Blueprint $table) {
            $table->string('external_ref', 80)->nullable()->after('auth_method');
            $table->string('email', 160)->nullable()->after('external_ref');
            $table->string('plan_type', 40)->nullable()->after('email');
            $table->string('auth_status', 40)->default('not_verified')->after('plan_type');
            $table->string('availability', 40)->default('unavailable')->after('auth_status');
            $table->boolean('is_default')->default(false)->after('availability');
            $table->json('usage_snapshot')->nullable()->after('is_default');
            $table->timestamp('last_synced_at')->nullable()->after('usage_snapshot');
            $table->index(['user_id', 'external_ref']);
        });

        Schema::table('ai_models', function (Blueprint $table) {
            $table->uuid('account_id')->nullable()->after('provider_id');
            $table->json('reasoning_efforts')->nullable()->after('capabilities');
            $table->string('default_reasoning_effort', 24)->nullable()->after('reasoning_efforts');
            $table->string('execution_surface', 40)->default('catalog_only')->after('execution_key');
            $table->boolean('favorite')->default(false)->after('enabled');
            $table->timestamp('last_synced_at')->nullable()->after('favorite');
            $table->index(['user_id', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'account_id']);
            $table->dropColumn(['account_id', 'reasoning_efforts', 'default_reasoning_effort', 'execution_surface', 'favorite', 'last_synced_at']);
        });

        Schema::table('ai_accounts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'external_ref']);
            $table->dropColumn(['external_ref', 'email', 'plan_type', 'auth_status', 'availability', 'is_default', 'usage_snapshot', 'last_synced_at']);
        });
    }
};
