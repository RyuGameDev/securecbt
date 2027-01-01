<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $t) {
            $t->id();
            $t->string('name', 9)->unique();
            $t->boolean('active')->nullable()->unique();
            $t->dateTime('archived_at')->nullable();
        });
        Schema::create('semesters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academic_year_id')->constrained();
            $t->enum('name', ['Ganjil', 'Genap']);
            $t->dateTime('archived_at')->nullable();
            $t->unique(['academic_year_id', 'name']);
        });
        Schema::create('grade_levels', function (Blueprint $t) {
            $t->id();
            $t->string('name', 3)->unique();
            $t->dateTime('archived_at')->nullable();
        });
        DB::table('grade_levels')->insert([['name' => 'X'], ['name' => 'XI'], ['name' => 'XII']]);
        Schema::create('classrooms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academic_year_id')->constrained();
            $t->foreignId('grade_level_id')->constrained();
            $t->string('code', 32);
            $t->dateTime('archived_at')->nullable();
            $t->unique(['academic_year_id', 'code']);
        });
        foreach (['subjects', 'exam_rooms'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('code', 32)->unique();
                $t->string('name', 100);
                $t->dateTime('archived_at')->nullable();
            });
        }
        Schema::create('student_enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('classroom_id')->constrained();
            $t->dateTime('started_at');
            $t->dateTime('ended_at')->nullable();
            // NULL untuk semua riwayat, 1 untuk maksimal satu pendaftaran aktif.
            $t->boolean('current')->nullable();
            $t->unique(['user_id', 'current']);
            $t->index(['classroom_id', 'current', 'user_id']);
        });
        Schema::create('teaching_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('classroom_id')->constrained();
            $t->foreignId('subject_id')->constrained();
            $t->foreignId('semester_id')->constrained();
            $t->dateTime('archived_at')->nullable();
            $t->unique(['user_id', 'classroom_id', 'subject_id', 'semester_id'], 'assignment_unique');
            $t->index(['user_id', 'archived_at']);
        });
        Schema::create('import_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained();
            $t->string('kind', 16);
            $t->string('mode', 16);
            $t->foreignId('academic_year_id')->nullable()->constrained();
            $t->boolean('create_classes');
            $t->unsignedInteger('total');
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('succeeded')->default(0);
            $t->dateTime('expires_at')->index();
            $t->dateTime('created_at');
        });
        Schema::create('import_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('batch_id')->constrained('import_batches')->cascadeOnDelete();
            $t->unsignedInteger('line');
            $t->text('payload');
            $t->string('error', 255)->nullable();
            $t->string('operation', 18)->nullable();
            $t->unique(['batch_id', 'line']);
        });
    }

    public function down(): void
    {
        foreach (['import_rows', 'import_batches', 'teaching_assignments', 'student_enrollments', 'exam_rooms', 'subjects', 'classrooms', 'grade_levels', 'semesters', 'academic_years'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
