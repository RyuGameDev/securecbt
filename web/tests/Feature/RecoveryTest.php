<?php

namespace Tests\Feature;

use App\Services\Exams\ExamBuilder;
use App\Services\Media\MediaStore;
use App\Services\Security\Incidents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\ExamTestCase;

final class RecoveryTest extends ExamTestCase
{
    public function test_local_archive_checks_content_and_attempt_integrity_without_network(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        $s = $this->school();
        $file = app(MediaStore::class)->upload($s->teacher, UploadedFile::fake()->image('diagram.png', 20, 20));
        $exam = $this->exam($s, [$this->createQuestion($s, 'boolean', ['body' => 'Periksa gambar <img src="/media/'.$file->id.'" alt="Diagram">'])]);
        $a = $this->startExam($s, $exam);
        $question = $this->loadQuestion($a);
        $this->postJson('/siswa/ujian/'.$a->id.'/simpan', $this->payload($question, 'true'))->assertOk();
        $this->artisan('cbt:integrity')->assertSuccessful();
        DB::table('media_files')->where('id', $file->id)->update(['disk' => 'telegram']);
        $this->artisan('cbt:integrity --json')->assertSuccessful();
        $a->refresh()->update(['answered' => 0]);
        $this->artisan('cbt:integrity --json')->assertFailed();
        $a->update(['answered' => 1]);
        $this->artisan('cbt:integrity')->assertSuccessful();
        Storage::disk('local')->put('media/'.$file->id, 'berkas tidak utuh');
        $this->artisan('cbt:integrity')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_log_retention_is_bounded_previewable_and_respects_a_hold_and_unarchived_exams(): void
    {
        $s = $this->school();
        $exam = $this->exam($s, [$this->createQuestion($s)]);
        $a = $this->startExam($s, $exam);
        app(Incidents::class)->record($a, 'HEARTBEAT_TIMEOUT');
        DB::table('security_events')->where('exam_attempt_id', $a->id)->update(['created_at' => now()->subDays(366)]);
        DB::table('audit_logs')->insert(['action' => 'contoh.lama', 'created_at' => now()->subDays(366)]);
        $this->artisan('cbt:retention')->assertSuccessful();
        $this->assertDatabaseHas('audit_logs', ['action' => 'contoh.lama']);
        config(['privacy.hold' => true]);
        $this->artisan('cbt:retention --apply')->assertFailed();
        $this->assertDatabaseHas('audit_logs', ['action' => 'contoh.lama']);
        config(['privacy.hold' => false]);
        $this->artisan('cbt:retention --apply --limit=1')->assertSuccessful();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'contoh.lama']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'retensi.log']);
        $this->assertDatabaseHas('security_events', ['exam_attempt_id' => $a->id]);
        $this->postJson('/siswa/ujian/'.$a->id.'/kumpulkan', ['confirm' => true])->assertOk();
        app(ExamBuilder::class)->end($s->teacher, $exam, 'close');
        $this->artisan('cbt:retention --apply')->assertSuccessful();
        $this->assertDatabaseHas('security_events', ['exam_attempt_id' => $a->id]);
        app(ExamBuilder::class)->end($s->teacher, $exam->refresh(), 'archive');
        $this->artisan('cbt:retention --apply')->assertSuccessful();
        $this->assertDatabaseMissing('security_events', ['exam_attempt_id' => $a->id]);
        $this->assertDatabaseHas('exam_attempts', ['id' => $a->id, 'status' => 'SUBMITTED']);
    }

    public function test_demo_fails_closed_outside_local_or_demo_environment(): void
    {
        $this->artisan('cbt:demo --json')->assertFailed();
        $this->assertDatabaseCount('users',0);
    }
}
