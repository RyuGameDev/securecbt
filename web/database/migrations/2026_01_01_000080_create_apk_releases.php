<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apk_releases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->unsignedInteger('version_code')->unique();
            $t->string('version_name', 32);
            $t->string('path', 120);
            $t->char('sha256', 64)->unique();
            $t->unsignedInteger('size');
            $t->text('notes');
            $t->dateTime('created_at');
            $t->dateTime('published_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apk_releases');
    }
};
