<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('android_trust', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->json('roots');
            $t->json('revoked');
            $t->unsignedTinyInteger('unsupported');
            $t->dateTime('updated_at');
            $t->dateTime('valid_until');
        });
        Schema::create('client_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->char('binding', 64);
            $t->string('challenge', 64);
            $t->string('kind', 24);
            $t->dateTime('expires_at')->index();
            $t->dateTime('used_at')->nullable();
        });
        Schema::create('client_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('exam_attempt_id')->nullable()->constrained();
            $t->char('binding', 64);
            $t->string('client', 16);
            $t->string('kind', 24);
            $t->string('version', 50);
            $t->text('public_key')->nullable();
            $t->char('fingerprint', 64)->nullable();
            $t->json('capabilities');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('expires_at')->index();
            $t->dateTime('revoked_at')->nullable();
            $t->index(['exam_id', 'user_id', 'client', 'expires_at']);
        });
        Schema::create('request_nonces', function (Blueprint $t) {
            $t->foreignUuid('client_session_id')->constrained()->cascadeOnDelete();
            $t->uuid('nonce');
            $t->dateTime('expires_at')->index();
            $t->primary(['client_session_id', 'nonce']);
        });
    }

    public function down(): void
    {
        foreach (['request_nonces', 'client_sessions', 'client_challenges', 'android_trust'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
