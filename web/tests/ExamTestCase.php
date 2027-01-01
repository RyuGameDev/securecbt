<?php

namespace Tests;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Services\Exams\ExamBuilder;
use App\Services\Questions\QuestionBank;
use App\Support\Academics;
use Illuminate\Support\Str;

abstract class ExamTestCase extends SchoolTestCase
{
    protected function createQuestion(object $school, string $type = 'single', array $options = []): Question
    {
        $defs = [
            'single' => ['options' => [['html' => 'Hasil satu', 'correct' => 1], ['html' => 'Hasil dua'], ['html' => 'Tetap', 'fixed' => 1], ['html' => 'Hasil tiga']]],
            'multiple' => ['options' => [['html' => 'Ganjil', 'correct' => 1], ['html' => 'Positif', 'correct' => 1], ['html' => 'Negatif']]],
            'boolean' => ['truth' => 'true'],
            'matching' => ['options' => [['left' => 'Satu', 'html' => 'I'], ['left' => 'Dua', 'html' => 'II']]],
            'numeric' => ['number' => 0, 'tolerance' => 0.1],
            'short' => ['accepted' => "Dua\n2"],
            'essay' => ['rubric' => 'Proses 70%, kesimpulan 30%'],
        ];

        return app(QuestionBank::class)->save($school->teacher, array_replace([
            'assignment_id' => $school->assignment, 'kind' => $type, 'topic' => 'Bilangan', 'difficulty' => 'mudah', 'state' => 'ready',
            'weight' => 2, 'body' => 'Soal '.$type.' '.Str::random(6), 'shuffle' => 1, 'partial' => 1, 'explanation' => 'Pembahasan rahasia',
        ], $defs[$type], $options));
    }

    protected function settings(object $s, array $ids, array $extra = []): array
    {
        return array_replace([
            'assignment_id' => $s->assignment, 'title' => 'Ujian matematika', 'kind' => 'harian', 'room_id' => $s->room,
            'starts_at' => now()->subMinute()->toDateTimeString(), 'ends_at' => now()->addHours(2)->toDateTimeString(),
            'duration' => 60, 'max_attempts' => 1, 'max_score' => 100, 'minimum_score' => 75, 'mode' => 'PRACTICE', 'navigation' => 'free',
            'proctors' => [$s->proctor->id], 'selection' => 'manual', 'question_ids' => $ids, 'shuffle_questions' => 1, 'shuffle_options' => 1,
        ], $extra);
    }

    protected function exam(object $s, array $questions, array $overrides = []): Exam
    {
        $builder = app(ExamBuilder::class);
        $exam = $builder->draft($s->teacher, $this->settings($s, array_map(fn ($q) => $q->id, $questions), $overrides));
        $builder->schedule($s->teacher, $exam);

        return $exam->refresh();
    }

    protected function startExam(object $s, Exam $exam, array $payload = []): ExamAttempt
    {
        $this->loginAs($s->student);
        $this->post('/siswa/jadwal/'.$exam->id.'/mulai', $payload + ['rules' => 1])->assertSessionHasNoErrors()->assertRedirect();

        return ExamAttempt::where(['exam_id' => $exam->id, 'user_id' => $s->student->id, 'active' => 1])->firstOrFail();
    }

    protected function loadQuestion(ExamAttempt $attempt, ?int $position = null): array
    {
        return $this->postJson('/siswa/ujian/'.$attempt->id.'/soal', ['position' => $position])->assertOk()->json('question');
    }

    protected function payload(array $q, mixed $answer, bool $flag = false): array
    {
        return ['position' => $q['position'], 'question_id' => $q['id'], 'revision' => $q['revision'], 'request_id' => (string) Str::uuid(), 'answer' => $answer, 'flagged' => $flag];
    }

    protected function secondStudent(object $s): object
    {
        $student = $this->account('siswa', ['nis' => '00708', 'username' => '00708']);
        Academics::enroll($student,$s->class);

        return $student;
    }
}
