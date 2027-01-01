<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\ExamTestCase;

final class TrafficTest extends ExamTestCase
{
    public function test_limit_resets_and_is_not_shared_between_operations_or_students(): void
    {
        $this->freezeTime();
        $s = $this->school();
        $other = $this->secondStudent($s);
        $exam = $this->exam($s, [$this->createQuestion($s, 'boolean')]);
        $a = $this->startExam($s, $exam);
        $url = '/siswa/ujian/'.$a->id;
        $this->postJson($url.'/koneksi')->assertOk()->assertHeader('X-RateLimit-Remaining', '49');
        $key = ['user_id' => $s->student->id, 'operation' => 'attempt.heartbeat'];
        DB::table('attempt_request_limits')->where($key)->update(['hits' => 49]);
        $this->postJson($url.'/koneksi')->assertOk()->assertHeader('X-RateLimit-Remaining', '0');
        $this->postJson($url.'/koneksi')->assertStatus(429)->assertHeader('Retry-After', '60');
        $this->postJson($url.'/soal')->assertOk()->assertHeader('X-RateLimit-Remaining', '119');
        $s->student = $other;
        $b = $this->startExam($s, $exam);
        $this->postJson('/siswa/ujian/'.$b->id.'/koneksi')->assertOk()->assertHeader('X-RateLimit-Remaining', '49');
        $this->travel(60)->seconds();
        $this->loginAs(User::findOrFail($a->user_id))->postJson($url.'/koneksi')->assertOk()->assertHeader('X-RateLimit-Remaining', '49');
        $this->assertDatabaseHas('attempt_request_limits', $key + ['hits' => 1]);
    }
}
