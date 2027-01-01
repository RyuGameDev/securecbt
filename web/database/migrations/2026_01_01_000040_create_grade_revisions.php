<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $t) {
            $t->unsignedInteger('grade_revision')->default(0);
            $t->index(['user_id', 'grade_status', 'submitted_at'], 'student_results');
        });
        Schema::create('grade_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_attempt_id')->constrained();
            $t->foreignId('attempt_question_id')->nullable()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('action', 24);
            $t->decimal('before_points', 12, 4)->nullable();
            $t->decimal('after_points', 12, 4)->nullable();
            $t->decimal('before_score', 8, 2)->nullable();
            $t->decimal('after_score', 8, 2)->nullable();
            $t->text('previous_feedback')->nullable();
            $t->text('feedback')->nullable();
            $t->string('reason', 500);
            $t->dateTime('created_at');
            $t->index(['exam_attempt_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_revisions');
        Schema::table('exam_attempts', function (Blueprint $t) {
            $t->dropIndex('student_results');
            $t->dropColumn('grade_revision');
        });
    }
};
