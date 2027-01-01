<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->foreignId('current_unlock_id')->nullable()->constrained('exam_unlock_codes')->nullOnDelete();
        });
        DB::statement("UPDATE exam_attempts a SET current_unlock_id=(
            SELECT MAX(c.id) FROM exam_unlock_codes c
            WHERE c.exam_attempt_id=a.id AND c.user_id=a.user_id AND c.lock_generation=a.lock_generation
              AND c.revoked_at IS NULL AND c.used_at IS NULL
            ) WHERE a.active=1 AND a.status='LOCKED'");
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_unlock_id');
        });
    }
};
