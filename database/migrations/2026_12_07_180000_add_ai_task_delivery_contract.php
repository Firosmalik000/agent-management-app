<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->uuid('claim_key')->nullable();
            $table->uuid('completion_key')->nullable();
            $table->text('result')->nullable();
            $table->unique(['device_id', 'claim_key']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_tasks', function (Blueprint $table) {
            $table->dropUnique(['device_id', 'claim_key']);
            $table->dropColumn(['claim_key', 'completion_key', 'result']);
        });
    }
};
