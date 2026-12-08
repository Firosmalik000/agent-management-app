<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $t) {
            $t->string('intelligence_mode', 20)->default('adaptive');
            $t->string('autonomy_mode', 20)->default('balanced');
            $t->foreignUuid('execution_device_id')->nullable()->constrained('ai_devices')->restrictOnDelete();
        });
        Schema::table('ai_tasks', function (Blueprint $t) {
            $t->foreignUuid('execution_device_id')->nullable()->constrained('ai_devices')->restrictOnDelete();
            $t->json('execution_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_tasks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('execution_device_id');
            $t->dropColumn('execution_settings');
        });
        Schema::table('ai_conversations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('execution_device_id');
            $t->dropColumn(['intelligence_mode', 'autonomy_mode']);
        });
    }
};
