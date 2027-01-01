<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attempt_request_limits', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('operation', 30);
            $t->unsignedSmallInteger('hits');
            $t->unsignedBigInteger('expires_at')->index();
            $t->primary(['user_id', 'operation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_request_limits');
    }
};
