<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('family', 40);
            $t->boolean('enabled')->default(true);
            $t->string('registry_key', 60)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'registry_key']);
            $t->index(['user_id', 'name']);
        });
        Schema::create('ai_accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('provider_id')->constrained('ai_providers')->restrictOnDelete();
            $t->string('label', 100);
            $t->string('auth_method', 40);
            $t->boolean('enabled')->default(true);
            $t->timestamps();
            $t->index(['user_id', 'provider_id']);
        });
        Schema::create('ai_models', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('provider_id')->constrained('ai_providers')->restrictOnDelete();
            $t->string('name', 100);
            $t->string('model_key', 120);
            $t->json('capabilities');
            $t->unsignedInteger('context_budget')->default(8000);
            $t->boolean('enabled')->default(true);
            $t->string('execution_key', 60)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'execution_key']);
            $t->unique(['provider_id', 'model_key']);
        });
        Schema::create('ai_resource_preferences', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->foreignUuid('default_model_id')->nullable()->constrained('ai_models')->restrictOnDelete();
        });
        Schema::table('ai_conversations', fn (Blueprint $t) => $t->foreignUuid('model_id')->nullable()->constrained('ai_models')->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('ai_conversations', fn (Blueprint $t) => $t->dropConstrainedForeignId('model_id'));
        Schema::dropIfExists('ai_resource_preferences');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_accounts');
        Schema::dropIfExists('ai_providers');
    }
};
