<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\QuestionVersion;
use App\Services\Exams\Blueprint;
use App\Services\Questions\QuestionBank;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\ExamTestCase;

class ExamEngineTest extends ExamTestCase
{
    public function test_teacher_draft_schedule_preview_roles_and_stable_resume(): void
    {
        $s = $this->school();
        $first = $this->createQuestion($s);
        $second = $this->createQuestion($s, 'numeric');
        $this->loginAs($s->teacher)->get('/guru/ujian')->assertOk();
        $this->get('/guru/ujian/baru')->assertOk()->assertSee('Bilangan');
        $data = $this->settings($s, [$first->id, $second->id], ['token' => 'ABCD9876']);
        $this->post('/guru/ujian/simpan', $data)->assertSessionHasNoErrors();
        $exam = Exam::firstOrFail();
        $this->get('/guru/ujian/'.$exam->id.'/ubah')->assertOk();
        $this->get('/guru/ujian/'.$exam->id)->assertOk();
        $this->get('/guru/ujian/'.$exam->id.'/pratinjau')->assertOk();
        $this->assertDatabaseCount('exam_attempts', 0);
        $this->post('/guru/ujian/'.$exam->id.'/status', ['action' => 'schedule'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('exam_participants', 1);
        $this->loginAs($this->account('guru'))->get('/guru/ujian/'.$exam->id)->assertForbidden();
        $this->loginAs($s->student)->get('/siswa/jadwal')->assertOk()->assertSee($exam->title);
        $this->get('/siswa/jadwal/'.$exam->id)->assertOk()->assertDontSee('ABCD9876');
        $this->postJson('/siswa/jadwal/'.$exam->id.'/mulai', ['rules' => 1, 'token' => 'salah'])->assertUnprocessable();
        $attempt = $this->startExam($s, $exam, ['token' => 'ABCD9876']);
        $root = '/siswa/ujian/'.$attempt->id;
        $this->get($root)->assertOk()->assertDontSee('Pembahasan rahasia')->assertDontSee($first->current->body);
        $q = $this->loadQuestion($attempt);
        $response = $this->postJson($root.'/soal')->assertOk()->assertDontSee('key_data')->assertDontSee('explanation')->assertDontSee('correct')->assertDontSee('Pembahasan rahasia');
        $this->assertEquals($q, $response->json('question'));
        $this->assertSame($attempt->id, $this->startExam($s, $exam)->id);
        $this->assertDatabaseCount('exam_attempts', 1);
        $value = $q['kind'] === 'numeric' ? '0' : $q['options'][0]['id'];
        $payload = $this->payload($q, $value, true);
        $this->postJson($root.'/simpan', $payload)->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($root.'/simpan', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $this->postJson($root.'/simpan', $this->payload($q, null))->assertConflict();
        $this->postJson($root.'/simpan', array_replace($payload, ['question_id' => 999999]))->assertNotFound();
        $this->postJson($root.'/simpan', array_replace($payload, ['answer' => 'bukan-opsi', 'revision' => 1]))->assertUnprocessable();
        $this->assertDatabaseCount('attempt_answers', 1);
        $this->assertSame(1, $attempt->refresh()->answered);
        $this->loadQuestion($attempt, 2);
        $reload = $this->loadQuestion($attempt, 1);
        $this->assertSame($value, $reload['value']);
        $this->assertTrue($reload['flagged']);
        $this->assertSame($q['options'], $reload['options']);
        $this->postJson($root.'/koneksi', ['now' => 1])->assertOk()->assertJsonPath('deadline', $attempt->deadline->timestamp);
        $other = $this->account('siswa');
        $this->loginAs($other)->postJson($root.'/soal')->assertNotFound();
        $this->postJson('/siswa/jadwal/'.$exam->id.'/mulai', ['rules' => 1])->assertForbidden();
        $this->loginAs($s->student)->postJson($root.'/kumpulkan', [])->assertUnprocessable();
        $receipt = $this->postJson($root.'/kumpulkan', ['confirm' => true])->assertOk()->json('receipt');
        $this->postJson($root.'/kumpulkan', ['confirm' => true])->assertOk()->assertJsonPath('receipt', $receipt);
        $this->postJson($root.'/soal')->assertGone();
        $this->postJson('/siswa/jadwal/'.$exam->id.'/mulai', ['rules' => 1])->assertConflict();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ujian.dikumpulkan')->count());
    }

    public function test_blueprint_buckets_frozen_versions_and_option_order(): void
    {
        $s = $this->school();
        $items = [];
        for ($i = 0; $i < 8; $i++) {
            $items[] = $this->createQuestion($s, 'single', ['topic' => $i < 5 ? 'A' : 'B', 'difficulty' => $i < 5 ? 'mudah' : 'sulit']);
        }
        $rules = [['topic' => 'A', 'difficulty' => 'mudah', 'quota' => 2, 'weight' => 2], ['topic' => 'B', 'difficulty' => 'sulit', 'quota' => 1, 'weight' => 3]];
        $e = $this->exam($s, $items, ['selection' => 'pool', 'rules' => $rules]);
        $this->assertEquals(3, $e->question_count);
        $draws = [];
        for ($i = 0; $i < 20; $i++) {
            $draw = app(Blueprint::class)->draw($e);
            $this->assertSame(3, count(array_unique(array_column($draw, 'question_version_id'))));
            $this->assertEquals(7, array_sum(array_column($draw, 'weight')));
            $draws[] = json_encode($draw);
        }
        $this->assertGreaterThan(1, count(array_unique($draws)));
        $a = $this->startExam($s, $e);
        $rows = DB::table('attempt_questions')->where('exam_attempt_id', $a->id)->get();
        foreach ($rows as $row) {
            $v = QuestionVersion::findOrFail($row->question_version_id);
            $this->assertSame($v->options[2]['id'], json_decode($row->option_order, true)[2]);
        }
        $q = $this->loadQuestion($a);
        $old = QuestionVersion::find(DB::table('attempt_questions')->where('id', $q['id'])->value('question_version_id'));
        $item = collect($items)->firstWhere('id', $old->question_id);
        app(QuestionBank::class)->save($s->teacher, ['assignment_id' => $s->assignment, 'kind' => 'numeric', 'number' => 2, 'weight' => 8, 'body' => 'Revisi', 'version' => 1,
            'topic' => 'Berubah', 'state' => 'ready', 'difficulty' => 'mudah'], $item);
        $this->assertSame($q, $this->loadQuestion($a));
        $this->loginAs($s->teacher)->post('/guru/ujian/simpan', $this->settings($s, [], ['selection' => 'pool', 'rules' => [
            ['topic' => 'B', 'difficulty' => 'sulit', 'quota' => 99],
        ]]))->assertSessionHasErrors('question_ids');
        $this->assertDatabaseCount('exams', 1);
    }

    public function test_sequential_denies_return_and_deadline_finalizes_once_even_without_cron(): void
    {
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s), $this->createQuestion($s, 'short'), $this->createQuestion($s, 'essay')], ['navigation' => 'sequential', 'duration' => 1]);
        $a = $this->startExam($s, $e);
        $root = '/siswa/ujian/'.$a->id;
        $this->postJson($root.'/soal', ['position' => 3, 'from' => 1, 'advance' => true])->assertForbidden();
        $this->postJson($root.'/soal', ['position' => 2, 'from' => 1, 'advance' => true])->assertOk();
        $this->postJson($root.'/soal', ['position' => 1])->assertForbidden();
        $q = $this->loadQuestion($a);
        $this->assertSame(2, $q['position']);
        $this->travel(61)->seconds();
        $this->postJson($root.'/simpan', $this->payload($q, 'jawab'))->assertGone();
        $this->assertDatabaseCount('attempt_answers', 0);
        $this->assertSame('EXPIRED', $a->refresh()->status);
        $this->get($root)->assertOk()->assertSee('data-status="EXPIRED"', false)->assertSee('Kembali ke jadwal')->assertDontSee('answer-input');
        $this->artisan('cbt:finalize')->assertSuccessful();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ujian.waktu_habis')->count());
        $this->assertEquals($a->deadline, $a->submitted_at);
    }

    public function test_only_authorized_modes_and_session_binding(): void
    {
        $s = $this->school();
        $q = $this->createQuestion($s);
        $strict = $this->exam($s, [$q], ['mode' => 'STRICT']);
        $this->loginAs($s->student)->withHeaders(['User-Agent' => 'SafeExamBrowser', 'X-Official-App' => 'true'])
            ->postJson('/siswa/jadwal/'.$strict->id.'/mulai', ['rules' => 1])->assertForbidden();
        $this->assertDatabaseCount('exam_attempts', 0);
        $practice = $this->exam($s, [$q]);
        $a = $this->startExam($s, $practice);
        $this->postJson('/siswa/ujian/'.$a->id.'/gambar', ['id' => (string) Str::uuid(), 'position' => 1])->assertNotFound();
        $this->sessionIds[$s->student->id] = Str::random(40);
        $this->loginAs($s->student);
        $this->postJson('/siswa/ujian/'.$a->id.'/soal')->assertConflict();
        config(['exam.strict' => true]);
        $this->loginAs($s->teacher)->post('/guru/ujian/simpan',$this->settings($s,[$q->id]))->assertSessionHasErrors('mode');
    }
}
