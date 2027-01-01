<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('teaching_assignment_id')->constrained();
            $t->foreignId('exam_room_id')->constrained();
            $t->foreignId('parent_id')->nullable()->constrained('exams');
            $t->string('title', 180);
            $t->string('kind', 24);
            $t->text('instructions')->nullable();
            $t->enum('state', ['draft', 'scheduled', 'closed', 'archived'])->default('draft');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedSmallInteger('duration');
            $t->unsignedSmallInteger('late_minutes')->nullable();
            $t->unsignedTinyInteger('max_attempts');
            $t->decimal('max_score', 8, 2);
            $t->decimal('minimum_score', 8, 2);
            $t->string('token_hash')->nullable();
            $t->enum('mode', ['PRACTICE', 'COMPATIBILITY', 'STRICT']);
            $t->enum('navigation', ['free', 'sequential']);
            $t->boolean('shuffle_questions');
            $t->boolean('shuffle_options');
            $t->boolean('allow_review');
            $t->boolean('show_explanation');
            $t->boolean('allow_extra_time')->default(false);
            $t->unsignedSmallInteger('question_count');
            $t->json('roster_filter')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'state', 'starts_at']);
            $t->index(['state', 'ends_at']);
        });
        Schema::create('proctor_assignments', function (Blueprint $t) {
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->primary(['exam_id', 'user_id']);
            $t->index(['user_id', 'exam_id']);
        });
        Schema::create('exam_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained();
            $t->string('topic', 120)->nullable();
            $t->string('difficulty', 12)->nullable();
            $t->unsignedSmallInteger('quota');
            $t->decimal('override_weight', 8, 2)->nullable();
        });
        Schema::create('exam_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('exam_section_id')->constrained();
            $t->foreignId('question_version_id')->constrained();
            $t->decimal('weight', 8, 2);
            $t->unique(['exam_id', 'question_version_id']);
        });
        Schema::create('exam_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('student_enrollment_id')->constrained();
            $t->string('number', 64);
            $t->string('classroom', 32);
            $t->dateTime('attendance_at')->nullable();
            $t->foreignId('attendance_by')->nullable()->constrained('users');
            $t->unique(['exam_id', 'user_id']);
            $t->index(['user_id', 'exam_id']);
        });
        Schema::create('exam_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_participant_id')->constrained();
            $t->foreignId('exam_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unsignedSmallInteger('sequence');
            $t->enum('status', ['IN_PROGRESS', 'LOCKED', 'SUBMITTED', 'EXPIRED', 'INVALIDATED']);
            $t->boolean('active')->nullable();
            $t->string('client', 24);
            $t->string('client_version', 50)->nullable();
            $t->uuid('client_session_id')->nullable()->index();
            $t->char('binding', 64);
            $t->json('policy');
            $t->dateTime('started_at');
            $t->dateTime('deadline');
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('last_seen_at')->nullable();
            $t->unsignedInteger('lock_generation')->default(0);
            $t->unsignedSmallInteger('position')->default(1);
            $t->unsignedSmallInteger('answered')->default(0);
            $t->unsignedSmallInteger('extra_minutes')->default(0);
            $t->enum('grade_status', ['pending', 'graded', 'published', 'revised'])->nullable();
            $t->decimal('objective_points', 12, 4)->nullable();
            $t->decimal('essay_points', 12, 4)->nullable();
            $t->decimal('score', 8, 2)->nullable();
            $t->dateTime('published_at')->nullable();
            $t->unique(['exam_participant_id', 'sequence'], 'attempt_number');
            $t->unique(['user_id', 'active'], 'one_live_attempt');
            $t->index(['exam_id', 'status', 'last_seen_at'], 'monitor_exam');
            $t->index(['status', 'deadline']);
        });
        Schema::create('attempt_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_attempt_id')->constrained();
            $t->foreignId('question_version_id')->constrained();
            $t->unsignedSmallInteger('position');
            $t->json('option_order');
            $t->decimal('weight', 8, 2);
            $t->decimal('points', 12, 4)->nullable();
            $t->text('feedback')->nullable();
            $t->foreignId('graded_by')->nullable()->constrained('users');
            $t->dateTime('graded_at')->nullable();
            $t->unique(['exam_attempt_id', 'position']);
            $t->unique(['exam_attempt_id', 'question_version_id'], 'attempt_unique_version');
        });
        Schema::create('attempt_answers', function (Blueprint $t) {
            $t->foreignId('attempt_question_id')->primary()->constrained();
            $t->json('value')->nullable();
            $t->boolean('flagged');
            $t->uuid('request_id');
            $t->unsignedInteger('revision');
            $t->dateTime('saved_at');
        });
    }

    public function down(): void
    {
        foreach (['attempt_answers', 'attempt_questions', 'exam_attempts', 'exam_participants', 'exam_questions', 'exam_sections', 'proctor_assignments', 'exams'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
