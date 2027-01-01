<?php

namespace Tests\Feature;

use App\Services\Monitoring\Roster;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\ExamTestCase;

final class MonitorTest extends ExamTestCase
{
    public function test_scoped_projection_filters_attendance_and_polling(): void
    {
        $s = $this->school();
        $student2 = $this->secondStudent($s);
        $exam = $this->exam($s, [$this->createQuestion($s, 'short')], ['token' => 'awal-token']);
        $watch = '/pengawasan/'.$exam->id;
        $this->loginAs($s->teacher)->get($watch)->assertForbidden();
        $this->loginAs($this->account('pengawas'))->get('/pengawasan')->assertOk()->assertDontSee($exam->title);
        $this->get($watch)->assertForbidden();
        $this->loginAs($s->student)->get('/pengawasan')->assertForbidden();
        $this->loginAs($s->proctor)->get('/beranda')->assertOk()->assertSee($exam->title);
        $this->get('/pengawasan')->assertOk()->assertSee($exam->title);
        $person = DB::table('exam_participants')->where('user_id', $student2->id)->value('id');
        $this->post($watch.'/hadir/'.$person, ['present' => 1])->assertSessionHasNoErrors();
        $this->post($watch.'/catatan', ['reason' => 'Simulasi kelas pagi'])->assertSessionHasNoErrors();
        $this->post($watch.'/token', ['confirm' => 1])->assertOk()->assertDontSee('awal-token');
        $this->assertFalse(Hash::check('awal-token', $exam->refresh()->token_hash));
        $exam->update(['token_hash' => null]);
        $a = $this->startExam($s, $exam);
        $q = $this->loadQuestion($a);
        $this->postJson('/siswa/ujian/'.$a->id.'/simpan', $this->payload($q, 'Tidak boleh dilihat pengawas'))->assertOk();
        $this->loginAs($s->proctor)->get($watch)->assertOk()->assertSee('Simulasi kelas pagi')->assertSee('1 / 1')
            ->assertDontSee('Tidak boleh dilihat pengawas')->assertDontSee('Pembahasan rahasia')->assertDontSee('key_data');
        $first = $this->getJson($watch)->assertOk()->assertDontSee('Tidak boleh dilihat pengawas')->assertHeader('ETag');
        $tag = $first->headers->get('ETag');
        $this->getJson($watch, ['If-None-Match' => $tag])->assertStatus(304);
        $this->get($watch.'?status=NOT_STARTED')->assertOk()->assertSee($student2->nis)->assertDontSee('Periksa '.$s->student->name);
        $this->travel(34)->seconds();
        $this->getJson($watch, ['If-None-Match' => $tag])->assertOk()->assertSee('Terlambat');
        $t = app(Roster::class)->totals($exam);
        $this->assertEquals(2, $t['total']);
        $this->assertEquals(2, $t['present']);
        $this->assertEquals(1, $t['stale']);
        $this->postJson($watch.'/hadir/'.$a->exam_participant_id, ['present' => 0])->assertConflict();
        $this->loginAs($this->account('developer'))->get($watch)->assertOk()->assertDontSee('Tandai hadir')->assertDontSee('Ganti token');
        $this->post($watch.'/catatan', ['reason' => 'tanpa peran'])->assertForbidden();
        $this->get($watch.'/percobaan/'.$a->id)->assertOk()->assertDontSee('Konfirmasi tindakan');
    }

    public function test_exports_and_proctor_boundaries(): void
    {
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s, 'essay')]);
        $a = $this->startExam($s, $e);
        $watch = '/pengawasan/'.$e->id;
        $this->loginAs($s->proctor)->post($watch.'/catatan', ['reason' => 'Perangkat cadangan tersedia.'])->assertSessionHasNoErrors();
        $this->postJson($watch.'/percobaan/'.$a->id, ['reason' => 'Pemeriksaan oleh pengawas', 'confirm' => 1, 'action' => 'lock', 'generation' => 0])->assertOk();
        $this->get($watch.'/percobaan/'.$a->id)->assertOk()->assertSee('Dikunci oleh pengawas')->assertSee('Terbitkan kode buka');
        $this->get($watch.'?status=LOCKED')->assertOk()->assertSee($s->student->nis);
        $xlsx = $this->get($watch.'/berita-acara/xlsx')->assertOk()->streamedContent();
        $this->assertStringStartsWith('PK', $xlsx);
        $pdf = $this->get($watch.'/berita-acara/pdf')->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->loginAs($s->teacher)->get($watch.'/berita-acara/xlsx')->assertForbidden();
        $this->loginAs($this->account('pengawas'))->get($watch.'/berita-acara/pdf')->assertForbidden();
        $this->loginAs($s->student)->post($watch.'/token',['confirm' => 1])->assertForbidden();
    }
}
