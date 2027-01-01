<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\SebProfile;
use App\Services\Seb\Keys;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ExamTestCase;

final class SebTest extends ExamTestCase
{
    private string $bek;

    private string $ck;

    private string $quit;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        config(['exam.seb' => true]);
        Storage::fake('local');
        $this->bek = bin2hex(random_bytes(32));
        $this->ck = bin2hex(random_bytes(32));
        $this->quit = (string) Str::uuid();
        // Sampul sintetis untuk uji format. Tidak disertakan sebagai konfigurasi klien.
        $this->config = gzencode('pswd'.random_bytes(160));
    }

    private function fields(array $values = []): array
    {
        return $values + ['name' => 'Profil pengujian', 'platform' => 'iOS', 'version' => '3.8.1', 'confirmed' => 1, 'quit_key' => $this->quit,
            'bek' => $this->bek, 'ck' => $this->ck, 'profile' => UploadedFile::fake()->createWithContent('ujian.seb', $this->config)];
    }

    private function keys(string $url, bool $js): array
    {
        $bek = hash('sha256', $url.$this->bek);
        $ck = hash('sha256', $url.$this->ck);

        return $js ? ['X-CBT-SEB-BEK' => $bek, 'X-CBT-SEB-CK' => $ck, 'X-CBT-SEB-Version' => 'SEB_iOS_3.8.1_123_org.safeexambrowser'] :
            ['X-SafeExamBrowser-RequestHash' => $bek, 'X-SafeExamBrowser-ConfigKeyHash' => $ck];
    }

    public function test_profile_upload_permissions_protection_scope_and_expiring_link(): void
    {
        $s = $this->school();
        $q = $this->createQuestion($s);
        $exam = $this->exam($s, [$q], ['mode' => 'STRICT']);
        $other = $this->exam($s, [$q], ['mode' => 'STRICT']);
        $admin = $this->account('developer');
        $this->loginAs($s->teacher)->post('/admin/aplikasi/seb', $this->fields())->assertForbidden();
        $this->loginAs($admin)->get('/admin/aplikasi')->assertOk();
        foreach (['bad', gzencode('plnd'.random_bytes(50)), gzencode('pwcc'.random_bytes(50))] as $payload) {
            $this->post('/admin/aplikasi/seb', $this->fields(['profile' => UploadedFile::fake()->createWithContent('test.seb', $payload)]))->assertSessionHasErrors('profile');
        }
        $this->post('/admin/aplikasi/seb', $this->fields(['exam_id' => $exam->id]))->assertRedirect();
        $profile = SebProfile::firstOrFail();
        $this->assertNotSame($this->bek, DB::table('seb_profiles')->value('bek'));
        $this->assertNotSame($this->ck, DB::table('seb_profiles')->value('ck'));
        $this->get('/admin/aplikasi')->assertOk()->assertDontSee($this->bek)->assertDontSee($this->ck);
        $this->loginAs($s->student)->get(route('student.exam', $exam))->assertOk()->assertSee('Unduh .seb')->assertDontSee($this->quit);
        $this->get(route('student.exam', $other))->assertOk()->assertDontSee('Unduh .seb');
        $this->get(route('seb.file', [$exam, $profile]))->assertForbidden();
        $url = URL::temporarySignedRoute('seb.file', now()->addMinutes(5), [$exam, $profile]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/seb')->assertContent($this->config);
        $this->get(URL::temporarySignedRoute('seb.file', now()->addMinutes(5), [$other, $profile]))->assertNotFound();
        $unassigned = $this->account('siswa');
        $this->loginAs($unassigned)->get(route('student.exam', $exam))->assertForbidden();
        $this->post(route('seb.challenge', $exam))->assertForbidden();
        $this->travel(301)->seconds();
        $this->get($url)->assertForbidden();
    }

    public static function methods(): array
    {
        return [['seb_js'], ['seb_headers']];
    }

    #[DataProvider('methods')]
    public function test_binding_and_per_request_verification_of_both_keys(string $kind): void
    {
        $js = $kind === 'seb_js';
        $s = $this->school();
        $e = $this->exam($s, [$this->createQuestion($s, 'short')], ['mode' => 'STRICT']);
        $admin = $this->account('developer');
        $this->loginAs($admin)->post('/admin/aplikasi/seb', $this->fields())->assertSessionHasNoErrors();
        $profile = SebProfile::firstOrFail();
        $this->loginAs($s->student);
        foreach (['wrong', 'valid'] as $step) {
            $response = $this->post(route('seb.challenge', $e))->assertRedirect();
            $pageUrl = $response->headers->get('Location');
            $page = explode('?seb=', $pageUrl)[1];
            $this->get($pageUrl)->assertOk()->assertSee('seb-check');
            $url = route('seb.verify', [$e, $page]);
            $keys = $this->keys($js ? $pageUrl : $url, $js);
            if ($step === 'wrong') {
                $bad = $js ? ['X-CBT-SEB-Version' => 'SEB_iOS_3.8.2_123_org.safeexambrowser'] : ['X-SafeExamBrowser-ConfigKeyHash' => str_repeat('0', 64)];
                $this->postJson($url, compact('kind', 'page'), $bad + $keys)->assertForbidden();
                $this->postJson($url, compact('kind', 'page'), $keys)->assertForbidden();

                continue;
            }
            $session = $this->postJson($url, compact('kind', 'page'), $keys)->assertOk()->assertDontSee($this->bek)->json('session');
        }
        $headers = ['X-CBT-SEB' => $session, 'X-CBT-Nonce' => (string) Str::uuid()];
        $start = route('student.start', $e);
        $this->postJson($start, ['rules' => true], $headers + $this->keys($js ? $pageUrl : $start, $js))->assertOk();
        $a = ExamAttempt::firstOrFail();
        $this->assertSame('seb', $a->client);
        $shell = route('attempt.shell', $a);
        $actual = $shell.'?v='.$page;
        $this->get($shell)->assertRedirect($actual);
        $this->get($actual)->assertOk()->assertDontSee($this->quit);
        $question = route('attempt.question', $a);
        $this->postJson($question)->assertForbidden();
        $newHeaders = fn ($target) => ['X-CBT-Nonce' => (string) Str::uuid()] + $headers + $this->keys($js ? $actual : $target, $js);
        $valid = $newHeaders($question);
        $this->postJson($question, [], $valid)->assertOk()->assertDontSee('Pembahasan rahasia');
        $this->postJson($question, [], $valid)->assertForbidden();
        $this->assertDatabaseHas('security_events', ['type' => 'REQUEST_REPLAY']);
        $badKeys = $this->keys($js ? $pageUrl : $actual, $js);
        $this->postJson($question, [], $badKeys + $newHeaders($question))->assertForbidden();
        $this->postJson($question, [], $newHeaders($question))->assertStatus(423);
        $this->assertSame('LOCKED', $a->refresh()->status);
        $this->loginAs($s->proctor)->postJson(route('monitor.act', [$e, $a]), ['reason' => 'Pemeriksaan selesai', 'confirm' => 1, 'generation' => 1, 'action' => 'release'])->assertOk();
        $submit = route('attempt.submit', $a);
        $this->loginAs($s->student)->postJson($submit, ['confirm' => true], $newHeaders($submit))->assertOk()->assertJsonPath('quit', route('seb.quit', $this->quit));
        $this->get($actual)->assertOk()->assertSee('Keluar dari SEB')->assertSee(route('seb.quit', $this->quit))->assertDontSee('answer-input');
        $this->loginAs($admin)->post(route('distribution.seb.change', $profile), ['active' => 0])->assertSessionHasNoErrors();
        $this->loginAs($s->student)->postJson($submit, ['confirm' => true], $newHeaders($submit))->assertForbidden();
        $this->assertStringNotContainsString($this->bek, DB::table('audit_logs')->get()->toJson());
    }

    public function test_hash_keeps_exact_origin_query_order_and_discards_fragment(): void
    {
        $url = 'https://cbt.example.org:8443/siswa?id=2%20A&x=0';
        $keys = app(Keys::class);
        $this->assertSame(hash('sha256',$url.$this->bek),$keys->digest($url.'#soal',strtoupper($this->bek)));
        $this->assertNotSame($keys->digest($url,$this->bek),$keys->digest(str_replace('%20','+',$url),$this->bek));
    }
}
