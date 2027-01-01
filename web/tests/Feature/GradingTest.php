<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\QuestionVersion;
use App\Services\Grading\Report;
use App\Services\Questions\QuestionBank;
use App\Support\Workbook;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\ExamTestCase;

class GradingTest extends ExamTestCase
{
    public function test_objective_essay_publish_history_regrade_export_and_makeup(): void
    {
        $s = $this->school();
        $other = $this->secondStudent($s);
        $questions = [];
        foreach (array_keys(QuestionBank::TYPES) as $type) {
            $questions[] = $this->createQuestion($s, $type);
        }
        $exam = $this->exam($s, $questions, ['allow_review' => true, 'show_explanation' => true, 'minimum_score' => 95]);
        $a = $this->startExam($s, $exam);
        $root = '/siswa/ujian/'.$a->id;
        $teacher = '/guru/nilai/'.$exam->id;
        $review = $teacher.'/'.$a->id;
        $student = '/siswa/hasil/'.$a->id;
        $essayId = null;
        for ($i = 1; $i <= 7; $i++) {
            $q = $this->loadQuestion($a, $i);
            $key = QuestionVersion::findOrFail(DB::table('attempt_questions')->where('id', $q['id'])->value('question_version_id'))->key_data;
            $value = match ($q['kind']) {
                'numeric' => '0,1','short' => 'dUa','essay' => 'Penalaran saya','single','boolean' => $key['answers'][0],
                'multiple','matching' => $key['answers'],
            };
            if ($q['kind'] === 'essay') {
                $essayId = $q['id'];
            }
            $this->postJson($root.'/simpan', $this->payload($q, $value))->assertOk();
        }
        $this->loginAs($s->teacher)->get($review)->assertNotFound();
        $this->loginAs($s->student)->postJson($root.'/kumpulkan', ['confirm' => true])->assertOk();
        $a->refresh();
        $this->assertSame('pending', $a->grade_status);
        $this->assertNull($a->score);
        $this->assertEquals(12, $a->objective_points);
        $this->get('/siswa/hasil')->assertOk()->assertSee('Menunggu koreksi');
        $this->get($student)->assertNotFound();
        $this->loginAs($s->proctor)->get($review)->assertForbidden();
        $this->loginAs($this->account('guru'))->get($review)->assertForbidden();
        $this->get('/guru/nilai/ekspor/xlsx?exam='.$exam->id)->assertForbidden();
        $this->loginAs($s->teacher)->get('/guru/nilai')->assertOk();
        $this->get($teacher)->assertOk();
        $this->get($review)->assertOk()->assertSee('Penalaran saya');
        $this->post($teacher.'/publikasi', ['publish' => 1])->assertSessionHasErrors('publish');
        $this->post('/guru/ujian/'.$exam->id.'/status', ['action' => 'close'])->assertSessionHasNoErrors();
        $this->post($teacher.'/publikasi', ['publish' => 1])->assertSessionHasNoErrors();
        $this->assertSame('pending', $a->refresh()->grade_status);
        $input = ['item' => $essayId, 'score' => 1, 'revision' => $a->grade_revision, 'reason' => 'Argumen belum lengkap', 'feedback' => 'Tinjau bagian akhir'];
        $this->post($review.'/esai', ['score' => 3] + $input)->assertSessionHasErrors('score');
        $this->post($review.'/esai', $input)->assertSessionHasNoErrors();
        $this->assertSame(92.86, $a->refresh()->score);
        $this->post($review.'/esai', $input)->assertConflict();
        $this->assertDatabaseHas('grade_revisions', ['user_id' => $s->teacher->id, 'after_score' => '92.86', 'before_score' => null, 'reason' => 'Argumen belum lengkap']);
        $this->get('/guru/ujian/baru?source='.$exam->id.'&variant=remedial')->assertOk()->assertSee('Remedial · Ujian matematika')->assertSee('name="participants[]" value="'.$s->student->id.'" checked', false);
        $this->get('/guru/ujian/baru?source='.$exam->id.'&variant=susulan')->assertOk()->assertSee('Ujian susulan · Ujian matematika')->assertSee('name="participants[]" value="'.$other->id.'" checked', false);
        foreach (['remedial' => $s->student, 'susulan' => $other] as $kind => $target) {
            $this->post('/guru/ujian/simpan', $this->settings($s, [$questions[0]->id], ['kind' => $kind, 'parent_id' => $exam->id, 'subset' => 1, 'participants' => [$target->id]]))->assertSessionHasNoErrors();
            $follow = Exam::where('kind', $kind)->firstOrFail();
            $this->post('/guru/ujian/'.$follow->id.'/status', ['action' => 'schedule'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('exam_participants', ['user_id' => $target->id, 'exam_id' => $follow->id]);
            $this->assertSame(1, DB::table('exam_participants')->where('exam_id', $follow->id)->count());
        }
        $this->loginAs($s->student)->get('/siswa/hasil')->assertDontSee('92.86');
        $this->loginAs($s->teacher)->post($teacher.'/publikasi', ['publish' => 1])->assertSessionHasNoErrors();
        $this->loginAs($s->student)->get('/siswa/hasil')->assertSee('92.86');
        $this->get($student)->assertOk()->assertSee('Pembahasan rahasia')->assertSee('Tinjau bagian akhir')->assertDontSee('key_data');
        $this->loginAs($other)->get($student)->assertNotFound();
        $this->loginAs($s->teacher);
        $xlsx = $this->get('/guru/nilai/ekspor/xlsx?details=1&exam='.$exam->id)->assertOk()->streamedContent();
        $file = tempnam(sys_get_temp_dir(), 'nilai');
        try {
            file_put_contents($file, $xlsx);
            $book = IOFactory::load($file);
            $this->assertSame(6, $book->getSheetCount());
            $sheet = $book->getSheetByName('Daftar nilai');
            $this->assertSame('A4', $sheet->getFreezePane());
            $this->assertGreaterThanOrEqual(24, $sheet->getColumnDimension('S')->getWidth());
            $this->assertGreaterThanOrEqual(24, $sheet->getColumnDimension('T')->getWidth());
            $this->assertSame(['A', 'D'], $sheet->getPageSetup()->getColumnsToRepeatAtLeft());
            $this->assertSame(3, $sheet->getPageSetup()->getFitToWidth());
            $this->assertGreaterThanOrEqual(49, $book->getSheetByName('Ringkasan')->getColumnDimension('B')->getWidth());
            $this->assertSame('A1:Z'.$sheet->getHighestDataRow(), $sheet->getPageSetup()->getPrintArea());
            $this->assertSame('00001', $book->getSheetByName('Perlu remedial')->getCell('B4')->getValue());
            $this->assertSame('s', $sheet->getCell('B4')->getDataType());
            $this->assertSame(92.86, $book->getSheetByName('Perlu remedial')->getCell('P4')->getValue());
            $this->assertSame(10, $book->getSheetByName('Detail jawaban')->getHighestDataRow());
            $this->assertSame('00708', $book->getSheetByName('Belum mengikuti')->getCell('B4')->getValue());
        } finally {
            unlink($file);
        }
        $this->assertStringStartsWith('%PDF-', $this->get('/guru/nilai/ekspor/pdf?exam='.$exam->id)->assertOk()->getContent());
        $this->assertStringContainsString('92.86', $this->get('/guru/nilai/ekspor/csv?exam='.$exam->id.'&result=fail')->assertOk()->streamedContent());
        $this->post($review.'/hitung', ['revision' => $a->refresh()->grade_revision, 'reason' => 'Verifikasi hasil ujian'])->assertSessionHasNoErrors();
        $this->assertSame('revised', $a->refresh()->grade_status);
        $this->assertSame(92.86, $a->score);
        $this->post($review.'/esai', ['score' => 2, 'revision' => $a->grade_revision] + $input)->assertSessionHasNoErrors();
        $this->assertSame(100.0, $a->refresh()->score);
        $this->assertDatabaseCount('grade_revisions', 3);
        $this->loginAs($s->student)->get($student)->assertNotFound();
    }

    public function test_csv_is_text_safe_and_analysis_rejects_insufficient_sample(): void
    {
        $response = app(Workbook::class)->csv('uji', ['Nama'], [['=1+3'], ['  @nama'], ['+nama'], ['-nama']]);
        ob_start();
        $response->sendContent();
        $raw = ob_get_clean();
        foreach (["'=1+3", "'  @nama", "'+nama", "'-nama"] as $text) {
            $this->assertStringContainsString($text, $raw);
        }
        $s = $this->school();
        $exam = $this->exam($s, [$this->createQuestion($s, 'short')]);
        $a = $this->startExam($s, $exam);
        $this->postJson('/siswa/ujian/'.$a->id.'/kumpulkan', ['confirm' => 1])->assertOk();
        $report = app(Report::class);
        $people = $report->roster($report->exams($s->teacher, [])->get());
        $this->assertNull($report->analysis($people)[0]['discrimination']);
        $this->assertSame(1, $report->summary($people)['Distribusi 0–<20%']);
        $this->assertEquals(0, $a->refresh()->score);
    }
}
