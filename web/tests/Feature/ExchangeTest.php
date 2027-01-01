<?php

namespace Tests\Feature;

use App\Models\Question;
use Illuminate\Http\UploadedFile;
use Tests\SchoolTestCase;

class ExchangeTest extends SchoolTestCase
{
    public function test_moodle_formats_and_draft_round_trip(): void
    {
        $s = $this->school();
        $this->loginAs($s->teacher);
        $this->get('/guru/soal')->assertOk();
        $this->get('/guru/soal/baru')->assertOk();
        $this->get('/guru/soal/pertukaran')->assertOk();
        $gift = "::Pilih::Bilangan genap {=4 ~3 ~5}\n\nGenap? {TRUE}\n\nAngka {#2:0.05}\n\nJawab {=dua =2}\n\nPasangkan {=satu -> 1 =dua -> 2}\n\nUraikan {}";
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<quiz>
<question type="category"><category><text>contoh</text></category></question>
<question type="multichoice"><questiontext><text>Bilangan positif</text></questiontext><single>false</single>
<answer fraction="50"><text>1</text></answer><answer fraction="50"><text>2</text></answer><answer fraction="0"><text>-1</text></answer></question>
<question type="numerical"><questiontext><text>Nilai nol</text></questiontext><answer fraction="100"><text>0</text><tolerance>0.1</tolerance></answer></question>
</quiz>
XML;
        $base = ['assignment_id' => $s->assignment, 'topic' => 'Uji', 'rubric' => 'Pedoman esai'];
        foreach (['bank.gift' => $gift, 'soal.xml' => $xml] as $file => $content) {
            $this->post('/guru/soal/impor', $base + ['file' => UploadedFile::fake()->createWithContent($file, $content)])->assertSessionHasNoErrors();
        }
        $this->assertSame(8, Question::where('state', 'draft')->count());
        $this->get('/guru/soal')->assertOk()->assertSee('Bilangan positif');
        $content = $this->get('/guru/soal/ekspor')->assertOk()->streamedContent();
        $this->post('/guru/soal/impor', $base + ['file' => UploadedFile::fake()->createWithContent('soal.xlsx', $content)])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 16);
        foreach (['bank.gift' => "Baik {T}\n\nKosong {=A ~A}", 'soal.xml' => '<!DOCTYPE quiz><quiz/>', 'angka.gift' => 'Nilai {~%40%ya ~%60%lain}'] as $file => $bad) {
            $this->post('/guru/soal/impor', $base + ['file' => UploadedFile::fake()->createWithContent($file, $bad)])->assertSessionHasErrors('file');
        }
        $this->assertDatabaseCount('questions', 16);
    }
}
