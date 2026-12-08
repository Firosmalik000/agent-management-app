<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_files', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('conversation_id')->constrained('ai_conversations')->restrictOnDelete();
            $t->string('name', 180);
            $t->string('mime', 100);
            $t->unsignedInteger('bytes');
            $t->string('path');
            $t->string('kind', 20);
            $t->timestamps();
            $t->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_files');
    }
};
