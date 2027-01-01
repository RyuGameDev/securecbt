<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Services\Exams\SessionSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\ExamTestCase;

final class SessionScheduleTest extends ExamTestCase
{
    private function upcoming(object $s, array $settings = []): Exam
    {
        return $this->exam($s, [$this->createQuestion($s)], $settings + [
            'starts_at' => now()->addDay()->toDateTimeString(), 'ends_at' => now()->addDay()->addHours(3)->toDateTimeString(),
        ]);
    }

    private function data(Exam $item): array
    {
        $service = app(SessionSchedule::class);
        $ids = $service->proctors($item);

        return [
            'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(2)->addHours(2)->format('Y-m-d\TH:i:s'),
            'room_id' => $item->exam_room_id, 'reason' => 'Perubahan pembagian ruang ujian', 'confirm' => 1,
            'proctors' => $ids, 'revision' => $service->revision($item, $ids),
        ];
    }

    public function test_only_administrator_can_adjust_scheduled_logistics_with_revision_and_audit(): void
    {
        $school = $this->school();
        $admin = $this->account('developer');
        $substitute = $this->account('pengawas', ['proctor_code' => 'P02']);
        $token = Str::random(12);
        $item = $this->upcoming($school, ['token' => $token]);
        $path = route('sessions.edit', $item);
        $payload = $this->data($item);
        $payload['room_id'] = DB::table('exam_rooms')->insertGetId(['code' => 'R2', 'name' => 'Ruang Cadangan']);
        $payload['proctors'] = [$substitute->id];

        foreach ([$school->student, $school->teacher, $school->proctor] as $user) {
            $this->loginAs($user)->get($path)->assertForbidden();
            $this->postJson($path, $payload)->assertForbidden();
        }
        $this->loginAs($admin)->get('/pengawasan')->assertOk()->assertSee('Atur sesi');
        $this->get($path)->assertOk()->assertSee('Ruang Cadangan')->assertDontSee('Pembahasan rahasia')
            ->assertDontSee($item->token_hash)->assertDontSee($token);
        $this->postJson($path, ['mode' => 'STRICT'] + $payload)->assertUnprocessable();
        $this->postJson($path, ['reason' => ''] + $payload)->assertUnprocessable();
        $this->postJson($path, ['confirm' => 0] + $payload)->assertUnprocessable();
        $this->postJson($path, ['proctors' => [$school->teacher->id]] + $payload)->assertUnprocessable();
        $this->postJson($path, ['room_id' => 999999] + $payload)->assertUnprocessable();
        $this->post($path, $payload)->assertSessionHasNoErrors()->assertRedirect(route('monitor.index'))->assertSessionHas('notice');
        $this->postJson($path, $payload)->assertConflict();
        $this->assertDatabaseMissing('proctor_assignments', ['exam_id' => $item->id, 'user_id' => $school->proctor->id]);
        $this->assertDatabaseHas('proctor_assignments', ['exam_id' => $item->id, 'user_id' => $substitute->id]);
        $this->assertDatabaseHas('exam_participants', ['exam_id' => $item->id, 'user_id' => $school->student->id]);
        $this->assertSame($payload['starts_at'], $item->refresh()->starts_at->format('Y-m-d\TH:i'));
        $this->assertSame($payload['room_id'], $item->exam_room_id);
        $this->assertSame('PRACTICE', $item->mode);
        $this->assertNotNull($item->token_hash);
        $this->assertFalse(Hash::check($token, $item->token_hash));
        $logs = DB::table('audit_logs')->where('action', 'sesi.diatur')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($admin->id, $logs[0]->user_id);
        $this->assertStringContainsString($payload['reason'], $logs[0]->context);
        $this->assertStringNotContainsString($token, $logs[0]->context);
        $this->loginAs($school->proctor)->get(route('monitor.show', $item))->assertForbidden();
        $this->post(route('monitor.token', $item), ['confirm' => 1])->assertForbidden();
        $this->loginAs($substitute)->get(route('monitor.show', $item))->assertOk();
        $this->post(route('monitor.token', $item), ['confirm' => 1])->assertOk();
        $this->assertDatabaseCount('exam_attempts', 0);
    }

    public function test_cannot_shorten_window_below_duration_or_modify_exam_already_open(): void
    {
        $s = $this->school();
        $exam = $this->upcoming($s);
        $data = $this->data($exam);
        $url = route('sessions.edit', $exam);
        $admin = $this->account('developer');
        $this->loginAs($admin)->postJson($url, ['starts_at' => now()->subMinute()->format('Y-m-d\TH:i')] + $data)->assertUnprocessable();
        $this->postJson($url, ['ends_at' => now()->addDays(2)->addMinutes(5)->format('Y-m-d\TH:i')] + $data)->assertUnprocessable();
        $this->travel(25)->hours();
        $this->get($url)->assertConflict();
        $this->postJson($url, $data)->assertConflict();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'sesi.diatur']);
    }

    public function test_shared_resources_require_explicit_confirmation(): void
    {
        $s = $this->school();
        $item = $this->upcoming($s);
        $this->upcoming($s, ['starts_at' => now()->addDays(2)->toDateTimeString(), 'ends_at' => now()->addDays(2)->addHours(3)->toDateTimeString()]);
        $data = $this->data($item);
        $url = route('sessions.edit', $item);
        $this->loginAs($this->account('developer'))->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('share');
        $this->post($url, ['share' => 1] + $data)->assertSessionHasNoErrors()->assertRedirect(route('monitor.index'));
        $this->assertStringContainsString('Pemakaian bersama disetujui',DB::table('audit_logs')->where('action','sesi.diatur')->value('context'));
    }
}
