<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained();
            $t->string('disk', 16);
            $t->string('mime', 32);
            $t->char('sha256', 64);
            $t->unsignedInteger('size');
            $t->unsignedSmallInteger('width');
            $t->unsignedSmallInteger('height');
            $t->text('remote_id')->nullable();
            $t->dateTime('created_at')->index();
            $t->unique(['user_id', 'sha256']);
        });
        Schema::create('questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('subject_id')->constrained();
            $t->foreignId('semester_id')->constrained();
            $t->foreignId('grade_level_id')->constrained();
            $t->string('topic', 120);
            $t->string('competency', 180)->nullable();
            $t->string('tags', 255)->nullable();
            $t->enum('difficulty', ['mudah', 'sedang', 'sulit']);
            $t->enum('state', ['draft', 'ready', 'archived']);
            $t->unsignedInteger('version');
            $t->timestamps();
            $t->index(['user_id', 'subject_id', 'state']);
            $t->index(['subject_id', 'grade_level_id', 'difficulty', 'topic'], 'question_pool');
        });
        Schema::create('question_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('question_id')->constrained();
            $t->unsignedInteger('version');
            $t->string('kind', 16);
            $t->mediumText('body');
            $t->json('options');
            $t->json('prompts');
            $t->json('key_data');
            $t->json('category');
            $t->decimal('weight', 8, 2);
            $t->boolean('shuffle');
            $t->text('explanation')->nullable();
            $t->dateTime('created_at');
            $t->unique(['question_id', 'version']);
        });
        Schema::create('question_media', function (Blueprint $t) {
            $t->foreignId('question_version_id')->constrained();
            $t->foreignUuid('media_file_id')->constrained();
            $t->primary(['question_version_id', 'media_file_id']);
        });
        Schema::create('question_shares', function (Blueprint $t) {
            $t->foreignId('question_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->primary(['question_id', 'user_id']);
            $t->index(['user_id', 'question_id']);
        });
    }

    public function down(): void
    {
        foreach (['question_shares', 'question_media', 'question_versions', 'questions', 'media_files'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
