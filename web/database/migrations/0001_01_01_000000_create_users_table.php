<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username', 64)->unique();
            $t->string('name', 150);
            $t->string('email', 190)->nullable()->unique();
            $t->string('password');
            $t->string('nis', 32)->nullable()->unique();
            $t->string('nisn', 10)->nullable()->unique();
            $t->string('teacher_code', 32)->nullable()->unique();
            $t->string('proctor_code', 32)->nullable()->unique();
            $t->string('nip', 32)->nullable()->unique();
            $t->enum('status', ['aktif', 'nonaktif', 'lulus', 'mutasi'])->default('aktif')->index();
            $t->boolean('must_change')->default(true);
            $t->unsignedInteger('auth_version')->default(1);
            $t->dateTime('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->string('name', 16)->primary();
        });
        DB::table('roles')->insert(array_map(fn ($role) => ['name' => $role], ['developer', 'guru', 'pengawas', 'siswa']));
        Schema::create('role_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained();
            $t->string('role', 16);
            $t->foreign('role')->references('name')->on('roles');
            $t->primary(['user_id', 'role']);
            $t->index(['role', 'user_id']);
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action', 80)->index();
            $t->string('target', 120)->nullable()->index();
            $t->json('context')->nullable();
            $t->dateTime('created_at')->index();
        });
        Schema::create('system_settings', function (Blueprint $t) {
            $t->string('name', 64)->primary();
            $t->text('value');
            $t->dateTime('updated_at');
        });
    }

    public function down(): void
    {
        foreach (['system_settings', 'audit_logs', 'sessions', 'role_user', 'roles', 'users'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
