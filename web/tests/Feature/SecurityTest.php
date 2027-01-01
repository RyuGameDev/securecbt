<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Services\Security\Incidents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\ExamTestCase;

final class SecurityTest extends ExamTestCase
{
    private function action(ExamAttempt $a, string $name, array $extra = []): array
    {
        return $extra + ['action' => $name, 'confirm' => true, 'generation' => $a->refresh()->lock_generation, 'reason' => 'Pendampingan di ruang kelas'];
    }

    private function event(string $name, ?int $duration = null): array
    {
        return ['type' => $name, 'event_id' => (string) Str::uuid(), 'duration_ms' => $duration];
    }

    public function test_monitoring_classifies_signals_and_protects_every_sensitive_endpoint(): void
    {
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s, 'short')]);
        $a = $this->startExam($s, $e);
        $url = '/siswa/ujian/'.$a->id;
        $q = $this->loadQuestion($a);
        $saved = $this->payload($q, 'jawaban siswa');
        $this->postJson($url.'/simpan', $saved)->assertOk();
        $this->postJson($url.'/kejadian', $this->event('MULTI_WINDOW'))->assertUnprocessable();
        $this->postJson($url.'/kejadian', $this->event('MANUAL_LOCK'))->assertUnprocessable();
        $this->postJson($url.'/kejadian', $this->event('TAB_RETURN'))->assertUnprocessable();
        foreach (['FOCUS_LOST', 'NETWORK_DISCONNECTED', 'TAB_HIDDEN', 'FULLSCREEN_EXIT'] as $name) {
            $this->postJson($url.'/kejadian', $this->event($name))->assertOk()->assertJsonPath('status', 'IN_PROGRESS');
        }
        $this->postJson($url.'/kejadian', $this->event('TAB_RETURN', 1200))->assertOk();
        $this->travel(5)->seconds();
        $event = $this->event('TAB_RETURN', 7500);
        $this->postJson($url.'/kejadian', $event)->assertOk()->assertJsonPath('status', 'IN_PROGRESS');
        $this->postJson($url.'/kejadian', $event)->assertOk();
        $this->postJson($url.'/kejadian', $this->event('TAB_RETURN', 9200))->assertJsonPath('status', 'IN_PROGRESS');
        $this->assertDatabaseCount('security_events', 7);
        $this->assertDatabaseHas('security_events', ['effect' => 'debounced']);
        $this->travel(5)->seconds();
        $this->postJson($url.'/kejadian', $this->event('TAB_RETURN', 12000))->assertOk()->assertJsonPath('status', 'LOCKED')->assertJsonPath('generation', 1);
        $this->get($url)->assertOk()->assertSee('Kode buka')->assertDontSee('jawaban siswa');
        foreach (['soal', 'simpan', 'gambar', 'kumpulkan'] as $path) {
            $this->postJson($url.'/'.$path, $saved + ['confirm' => 1])->assertStatus(423)->assertDontSee('jawaban siswa');
        }
        $this->postJson($url.'/koneksi')->assertOk()->assertJsonPath('status', 'LOCKED');
        $this->assertSame($a->id, $this->startExam($s, $e)->id);
        $this->assertSame('LOCKED', $a->refresh()->status);
        $this->travel(61)->minutes();
        $this->postJson($url.'/buka', ['code' => '00000000'])->assertGone();
        $this->assertSame('EXPIRED', $a->refresh()->status);
        $this->assertDatabaseCount('attempt_answers', 1);
    }

    public function test_unlock_bound_to_participant_generation_expiry_and_role(): void
    {
        $s = $this->school();
        $student2 = $this->secondStudent($s);
        $e = $this->exam($s, [$this->createQuestion($s, 'short')]);
        $a = $this->startExam($s, $e);
        $url = '/siswa/ujian/'.$a->id;
        $this->postJson($url.'/simpan', $this->payload($this->loadQuestion($a), 'jawaban privat'))->assertOk();
        $watch = '/pengawasan/'.$e->id.'/percobaan/'.$a->id;
        foreach ([$s->student, $s->teacher, $this->account('pengawas'), $this->account('developer')] as $unauthorized) {
            $this->loginAs($unauthorized)->postJson($watch, $this->action($a, 'lock'))->assertForbidden();
        }
        $this->loginAs($s->teacher)->get($watch)->assertForbidden();
        $this->loginAs($s->proctor)->get($watch)->assertOk()->assertDontSee('jawaban privat')->assertDontSee('Pembahasan rahasia');
        $this->postJson($watch, $this->action($a, 'lock', ['reason' => '']))->assertUnprocessable();
        $this->postJson($watch, $this->action($a, 'lock'))->assertOk();
        $this->postJson($watch, $this->action($a, 'extend', ['minutes' => 10]))->assertForbidden();
        $this->postJson($watch, $this->action($a, 'release', ['generation' => 0]))->assertConflict();
        $code1 = $this->postJson($watch, $this->action($a, 'code'))->assertOk()->json('code');
        $this->assertMatchesRegularExpression('/^[0-9]{8}$/D', $code1);
        $code2 = $this->postJson($watch, $this->action($a, 'code'))->assertOk()->json('code');
        $this->assertSame(1, DB::table('exam_unlock_codes')->whereNotNull('revoked_at')->count());
        $this->assertStringNotContainsString($code2, DB::table('audit_logs')->get()->toJson());
        $this->assertNotSame($code2, DB::table('exam_unlock_codes')->orderByDesc('id')->value('verifier'));
        $this->loginAs($student2)->postJson($url.'/buka', ['code' => $code2])->assertNotFound();
        $this->loginAs($s->student)->postJson($url.'/buka', ['code' => $code1])->assertUnprocessable();
        $this->postJson($url.'/buka', ['code' => $code2])->assertOk()->assertJsonPath('status', 'IN_PROGRESS');
        $this->postJson($url.'/buka', ['code' => $code2])->assertUnprocessable();
        $this->assertSame('jawaban privat', $this->loadQuestion($a)['value']);
        $this->loginAs($s->proctor)->postJson($watch, $this->action($a, 'lock'))->assertOk();
        $this->assertSame(2, $a->refresh()->lock_generation);
        $code3 = $this->postJson($watch, $this->action($a, 'code'))->assertOk()->json('code');
        $this->loginAs($s->student)->postJson($url.'/buka', ['code' => $code2])->assertUnprocessable();
        $this->travel(301)->seconds();
        $this->postJson($url.'/buka', ['code' => $code3])->assertUnprocessable();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson($url.'/buka', ['code' => 'abcdef'])->assertUnprocessable();
        }
        $this->postJson($url.'/buka', ['code' => $code3])->assertStatus(429);
        $this->loginAs($s->proctor)->post($watch, $this->action($a, 'code'))->assertOk()->assertSee('Kode buka ujian');
        $this->postJson($watch, $this->action($a, 'release'))->assertOk();
        $this->assertSame('IN_PROGRESS', $a->refresh()->status);
        $this->assertSame(1, DB::table('exam_unlock_codes')->whereNotNull('used_at')->count());
    }

    public function test_supervised_rebinding_does_not_unlock_or_change_answers(): void
    {
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s, 'short')], ['allow_extra_time' => true]);
        $a = $this->startExam($s, $e);
        $url = '/siswa/ujian/'.$a->id;
        $this->postJson($url.'/simpan', $this->payload($this->loadQuestion($a), 'jawaban awal'))->assertOk();
        $original = $a->deadline->timestamp;
        $old = $this->sessionIds[$s->student->id];
        $watch = '/pengawasan/'.$e->id.'/percobaan/'.$a->id;
        $detail = '/siswa/jadwal/'.$e->id;
        $this->loginAs($s->proctor)->postJson($watch, $this->action($a, 'extend', ['minutes' => 12]))->assertOk();
        $this->assertEquals($original + 720, $a->refresh()->deadline->timestamp);
        $code = $this->postJson($watch, $this->action($a, 'transfer'))->assertOk()->json('code');
        $this->postJson($watch, $this->action($a, 'release'))->assertConflict();
        $this->loginAs($s->student)->postJson($url.'/koneksi')->assertConflict();
        $this->sessionIds[$s->student->id] = Str::random(40);
        $this->loginAs($s->student)->get($detail)->assertOk()->assertSee('Kode pindah sesi');
        $this->postJson($url.'/soal')->assertConflict();
        $this->post($detail.'/pindah', ['code' => $code])->assertRedirect();
        $this->postJson($url.'/soal')->assertStatus(423);
        $this->postJson($detail.'/pindah', ['code' => $code])->assertConflict();
        $this->loginAs($s->proctor)->postJson($watch, $this->action($a, 'release'))->assertOk();
        $this->loginAs($s->student);
        $this->assertSame('jawaban awal', $this->loadQuestion($a)['value']);
        $this->sessionIds[$s->student->id] = $old;
        $this->loginAs($s->student)->postJson($url.'/soal')->assertConflict();
        $this->assertDatabaseCount('exam_attempts', 1);
    }

    public function test_admin_cannot_relax_deployment_or_disrupt_scheduled_exams(): void
    {
        $s = $this->school();
        $this->loginAs($s->teacher)->get('/admin/keamanan')->assertForbidden();
        $admin = $this->account('developer');
        $values = ['minimum_mode' => 'PRACTICE', 'grace' => 9, 'repeat' => 3];
        config(['exam.strict' => true]);
        $this->loginAs($admin)->get('/admin/keamanan')->assertOk();
        $this->postJson('/admin/keamanan', $values)->assertUnprocessable();
        config(['exam.strict' => false]);
        $this->post('/admin/keamanan', $values)->assertSessionHasNoErrors();
        $e = $this->exam($s, [$this->createQuestion($s)]);
        $this->loginAs($admin)->postJson('/admin/keamanan', ['minimum_mode' => 'STRICT'] + $values)->assertUnprocessable();
        $a = $this->startExam($s, $e);
        $this->assertEquals(['grace' => 9, 'repeat' => 3], $a->policy['rules']);
        $this->loginAs($admin)->post('/admin/keamanan', ['repeat' => 1] + $values)->assertSessionHasNoErrors();
        $this->assertEquals(3, $a->refresh()->policy['rules']['repeat']);
    }

    public function test_native_risk_rules_require_matching_client_and_debounce_duplicate_id(): void
    {
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s)]);
        $a = $this->startExam($s,$e);
        $id = (string) Str::uuid();
        // Hanya mesin aturan. Uji ini tidak memverifikasi perangkat Android.
        $a->client = 'android';
        foreach ([1, 2] as $_) {
            app(Incidents::class)->receive($a,'MULTI_WINDOW',$id,null);
        }
        $this->assertSame('LOCKED',$a->refresh()->status);
        $this->assertDatabaseCount('security_events',1);
        $this->assertDatabaseHas('security_events',['type' => 'MULTI_WINDOW', 'effect' => 'locked', 'severity' => 'violation']);
    }
}
