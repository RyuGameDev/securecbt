<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seb_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('exam_id')->nullable()->constrained();
            $t->string('name', 96);
            $t->enum('platform', ['iOS', 'Windows', 'macOS']);
            $t->string('version', 32);
            $t->string('path', 120);
            $t->char('digest', 64);
            $t->text('bek');
            $t->text('ck');
            $t->text('quit_key');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['active', 'exam_id']);
            $t->unique(['platform', 'version', 'digest', 'exam_id'], 'profile_unique_version');
        });
        Schema::table('client_sessions', function (Blueprint $t) {
            $t->foreignId('seb_profile_id')->nullable()->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('client_sessions', fn (Blueprint $t) => $t->dropConstrainedForeignId('seb_profile_id'));
        Schema::dropIfExists('seb_profiles');
    }
};
