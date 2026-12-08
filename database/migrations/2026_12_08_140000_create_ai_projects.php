<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_projects', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->text('instructions')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'updated_at']);
        });
        Schema::table('ai_conversations', fn (Blueprint $t) => $t->foreignUuid('project_id')->nullable()->constrained('ai_projects')->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('ai_conversations', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        Schema::dropIfExists('ai_projects');
    }
};
