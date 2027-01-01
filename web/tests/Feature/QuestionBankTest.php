<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Services\Questions\QuestionBank;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\SchoolTestCase;

class QuestionBankTest extends SchoolTestCase
{
    public function test_image_options_html_sanitization_formula_and_revision(): void
    {
        Storage::fake('local');
        $s = $this->school();
        $this->loginAs($s->teacher);
        $file = UploadedFile::fake()->image('grafik.png', 128, 96);
        $url = $this->postJson('/guru/soal/gambar', ['file' => $file])->assertCreated()->json('url');
        $this->postJson('/guru/soal/gambar', ['file' => $file])->assertCreated()->assertJsonPath('url', $url);
        $this->assertDatabaseCount('media_files', 1);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson('/guru/soal/gambar', ['file' => UploadedFile::fake()->createWithContent('foto.png', '<script>gagal</script>')])->assertUnprocessable();
        $image = '<img src="'.$url.'" alt="Grafik koordinat">';
        $form = ['assignment_id' => $s->assignment, 'kind' => 'single', 'topic' => 'Fungsi', 'difficulty' => 'mudah', 'state' => 'ready', 'weight' => 2,
            'body' => '<p onclick="alert(1)">Berapakah \(x^2\)?</p><script>alert(1)</script><iframe src="https://example.invalid"></iframe>'.$image,
            'options' => [['html' => 'A'.$image, 'correct' => 1], ['html' => 'B'], ['html' => 'C', 'fixed' => 1]], 'shuffle' => 1, 'explanation' => '<b>Benar</b>'];
        $this->post('/guru/soal/simpan', $form)->assertSessionHasNoErrors()->assertRedirect();
        $question = Question::firstOrFail();
        $v1 = $question->current;
        foreach (['script', 'onclick', 'iframe', 'example.invalid'] as $bad) {
            $this->assertStringNotContainsString($bad, $v1->body);
        }
        $this->assertStringContainsString('\(x^2\)', $v1->body);
        $this->assertStringContainsString($url, $v1->body);
        $this->assertStringContainsString($url, $v1->options[0]['html']);
        $this->assertDatabaseCount('question_media', 1);
        $form['body'] = 'Konten revisi';
        $form['version'] = 1;
        foreach ($form['options'] as $i => &$entry) {
            $entry['id'] = $v1->options[$i]['id'];
        }
        unset($entry);
        $this->post('/guru/soal/simpan/'.$question->id, $form)->assertSessionHasNoErrors();
        $this->assertSame(2, $question->refresh()->version);
        $this->assertSame($v1->key_data, $question->current->key_data);
        $this->assertStringNotContainsString('revisi', $v1->refresh()->body);
        $this->post('/guru/soal/simpan/'.$question->id, $form)->assertSessionHasErrors();
        $this->get('/guru/soal/'.$question->id)->assertOk()->assertSee('Konten revisi');
        $this->get('/guru/soal/'.$question->id.'/ubah')->assertOk();
        $this->post('/guru/soal/'.$question->id.'/salin')->assertRedirect();
        $this->assertDatabaseCount('questions', 2);
        $this->loginAs($this->account('guru'))->get('/guru/soal/'.$question->id)->assertForbidden();
        $this->get($url)->assertNotFound();
        $this->loginAs($s->proctor)->get($url)->assertForbidden();
        $this->get('/guru/soal/'.$question->id)->assertForbidden();
        $this->loginAs($s->student)->get('/guru/soal/baru')->assertForbidden();
    }

    public function test_seven_types_permissions_validation_and_archive(): void
    {
        $s = $this->school();
        $other = $this->account('guru');
        DB::table('teaching_assignments')->insert(['user_id' => $other->id, 'subject_id' => $s->subject, 'classroom_id' => $s->class, 'semester_id' => $s->semester]);
        $base = ['assignment_id' => $s->assignment, 'topic' => 'Dasar', 'body' => 'Contoh', 'weight' => 1, 'state' => 'ready', 'difficulty' => 'sedang'];
        $definitions = [
            'single' => ['options' => [['html' => 'Ya', 'correct' => 1], ['html' => 'Tidak']]],
            'multiple' => ['options' => [['html' => 'A', 'correct' => 1], ['html' => 'B', 'correct' => 1], ['html' => 'C']]],
            'boolean' => ['truth' => 'false'], 'matching' => ['options' => [['left' => 'I', 'html' => 'Satu'], ['left' => 'II', 'html' => 'Dua']]],
            'short' => ['accepted' => "0\nnol"], 'numeric' => ['number' => 0, 'tolerance' => 0.1], 'essay' => ['rubric' => 'Penalaran dan hasil akhir'],
        ];
        $this->loginAs($s->teacher);
        foreach ($definitions as $kind => $data) {
            $this->post('/guru/soal/simpan', $base + $data + ['kind' => $kind, 'shares' => [$other->id]])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('questions', 7);
        $this->post('/guru/soal/simpan', $base + ['kind' => 'single'])->assertSessionHasErrors('body');
        $this->post('/guru/soal/simpan', array_replace($base, ['kind' => 'essay', 'rubric' => 'Kriteria', 'body' => '<img src="/media/00000000-0000-4000-8000-000000000000" alt="asing">']))->assertSessionHasErrors('media');
        $q = Question::firstOrFail();
        $this->loginAs($other)->get('/guru/soal/'.$q->id)->assertOk();
        $this->get('/guru/soal/'.$q->id.'/ubah')->assertForbidden();
        $this->post('/guru/soal/arsip', ['ids' => [$q->id]])->assertForbidden();
        $this->loginAs($s->teacher)->post('/guru/soal/arsip', ['ids' => [$q->id]])->assertRedirect();
        $this->assertSame('archived', $q->refresh()->state);
        $this->assertCount(7,QuestionBank::TYPES);
    }
}
