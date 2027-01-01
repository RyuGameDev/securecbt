<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $t) {
            $t->boolean('transfer_pending')->default(false);
        });
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_attempt_id')->constrained();
            $t->uuid('event_id');
            $t->string('type', 48);
            $t->string('source', 20);
            $t->enum('severity', ['info', 'suspicious', 'high', 'violation']);
            $t->enum('effect', ['logged', 'debounced', 'locked', 'released', 'denied']);
            $t->unsignedInteger('lock_generation');
            $t->unsignedInteger('duration_ms')->nullable();
            $t->dateTime('created_at', 3);
            $t->unique(['exam_attempt_id', 'event_id']);
            $t->index(['exam_attempt_id', 'type', 'created_at']);
            $t->index('created_at');
        });
        Schema::create('exam_unlock_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_attempt_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('issued_by')->constrained('users');
            $t->unsignedInteger('lock_generation');
            $t->enum('purpose', ['unlock', 'transfer']);
            $t->string('verifier');
            $t->dateTime('created_at');
            $t->dateTime('expires_at')->index();
            $t->dateTime('used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->index(['exam_attempt_id', 'lock_generation']);
        });
        Schema::create('proctor_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('exam_participant_id')->nullable()->constrained();
            $t->foreignId('exam_attempt_id')->nullable()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('action', 32);
            $t->string('reason', 500);
            $t->unsignedSmallInteger('minutes')->nullable();
            $t->dateTime('created_at');
            $t->index(['exam_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['proctor_notes', 'exam_unlock_codes', 'security_events'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('exam_attempts', fn (Blueprint $t) => $t->dropColumn('transfer_pending'));
    }
};
