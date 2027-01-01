<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Services\Android\Attestation;
use App\Services\Android\Proof;
use App\Services\Android\Rejected;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\ExamTestCase;

final class AndroidProtocolTest extends ExamTestCase
{
    private \OpenSSLAsymmetricKey $key;

    private string $spki;

    protected function setUp(): void
    {
        parent::setUp();
        config(['exam.android.enabled' => true, 'exam.android.supervised' => true, 'exam.android.minimum' => 2,
            'exam.android.certificates' => [hash('sha256', 'synthetic-test-app')], 'exam.android.package' => 'id.schoolcbt.exam']);
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->spki = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/', '', openssl_pkey_get_details($this->key)['key']);
    }

    private function sign(string $data): string
    {
        $this->assertTrue(openssl_sign($data, $signature, $this->key, OPENSSL_ALGO_SHA256));

        return base64_encode($signature);
    }

    private function headers(string $session, string $path, array $payload, int $attempt = 0, int $offset = 0): array
    {
        $nonce = (string) Str::uuid();
        $time = (string) (now()->timestamp + $offset);
        $canonical = implode("\n", ['CBT-1', config('app.url'), 'POST', $path, hash('sha256', json_encode($payload)), $time, $nonce, $session, (string) $attempt]);

        return ['X-CBT-Android' => $session, 'X-CBT-Nonce' => $nonce, 'X-CBT-Time' => $time, 'X-CBT-Signature' => $this->sign($canonical)];
    }

    private function registration(string $path, string $kind = 'supervised'): array
    {
        $data = $this->postJson($path.'/android/tantangan', ['kind' => $kind])->assertOk()->json();

        return ['id' => $data['id'], 'public_key' => $this->spki, 'version' => 2,
            'signature' => $this->sign(base64_decode($data['challenge'])), 'certificate_chain' => []];
    }

    public function test_explicit_compatibility_approval_and_possession_on_every_operation(): void
    {
        $s = $this->school();
        $exam = $this->exam($s, [$this->createQuestion($s, 'short')], ['mode' => 'COMPATIBILITY']);
        $root = '/siswa/jadwal/'.$exam->id;
        $start = $root.'/mulai';
        $this->loginAs($s->student)->get('/identitas-sekolah')->assertJsonPath('minimum', 2);
        $this->get($root)->assertOk()->assertSee('perangkat terbatas');
        $this->postJson($start, ['rules' => 1])->assertForbidden();
        $data = $this->registration($root);
        $registration = $this->postJson($root.'/android/verifikasi', $data)->assertOk()->assertJsonPath('pending', true)->json();
        $this->postJson($root.'/android/verifikasi', $data)->assertForbidden();
        $session = $registration['session'];
        $post = ['rules' => 1];
        $this->postJson($start, $post, $this->headers($session, $start, $post))->assertForbidden();
        $this->postJson($root.'/android/status', compact('session'))->assertOk()->assertJsonPath('approved', false);
        $approve = '/pengawasan/'.$exam->id.'/perangkat';
        $body = compact('session') + ['fingerprint' => $registration['fingerprint'], 'reason' => 'Pemeriksaan perangkat lokal', 'confirm' => 1];
        $this->loginAs($s->teacher)->postJson($approve, $body)->assertForbidden();
        $this->loginAs($s->proctor)->postJson($approve, ['fingerprint' => 'zzzzzzzzzzzz'] + $body)->assertUnprocessable();
        $this->post($approve, $body)->assertSessionHasNoErrors();
        $this->loginAs($s->student)->postJson($root.'/android/status', compact('session'))->assertJsonPath('approved', true);
        $this->postJson($start, $post, $this->headers($session, $start, $post, 0, -100))->assertForbidden();
        $this->postJson($start, $post, $this->headers($session, $start, ['rules' => 0]))->assertForbidden();
        $response = $this->postJson($start, $post, $this->headers($session, $start, $post))->assertOk();
        $id = $response->json('attempt');
        $this->assertDatabaseHas('client_sessions', ['id' => $session, 'exam_attempt_id' => $id, 'approved_by' => $s->proctor->id]);
        $base = '/siswa/ujian/'.$id;
        $this->get($base)->assertOk()->assertDontSee('Pembahasan rahasia');
        foreach (['soal', 'gambar', 'simpan', 'koneksi', 'buka', 'kejadian', 'kumpulkan'] as $endpoint) {
            $this->postJson($base.'/'.$endpoint)->assertForbidden();
        }
        $question = $base.'/soal';
        $h = $this->headers($session, $question, [], $id);
        $this->postJson($question, [], $h)->assertOk()->assertDontSee('Pembahasan rahasia');
        $this->postJson($question, [], $h)->assertForbidden();
        $this->assertDatabaseHas('security_events', ['exam_attempt_id' => $id, 'type' => 'REQUEST_REPLAY', 'effect' => 'denied']);
        $this->postJson($base.'/koneksi', [], $this->headers($session, $question, [], $id))->assertForbidden();
        $this->postJson($question, ['position' => 1], $this->headers($session, $question, [], $id))->assertForbidden();
        $this->postJson($question, [], $this->headers($session, $question, [], $id + 1))->assertForbidden();
        $this->postJson($question.'?x=1', [], $this->headers($session, $question, [], $id))->assertForbidden();
        $path = $base.'/kejadian';
        $event = ['event_id' => (string) Str::uuid(), 'type' => 'APP_BACKGROUND'];
        $this->postJson($path, $event, $this->headers($session, $path, $event, $id))->assertOk()->assertJsonPath('status', 'LOCKED');
        $this->postJson($question, [], $this->headers($session, $question, [], $id))->assertStatus(423);
        $this->travel(16)->minutes();
        $this->postJson($question, [], $this->headers($session, $question, [], $id))->assertForbidden();
        $this->assertSame('LOCKED', ExamAttempt::find($id)->status);
    }

    public function test_interrupted_android_submission_can_reopen_trusted_receipt_until_expiry(): void
    {
        $school = $this->school();
        $exam = $this->exam($school, [$this->createQuestion($school, 'short')], ['mode' => 'COMPATIBILITY']);
        $root = '/siswa/jadwal/'.$exam->id;
        $this->loginAs($school->student);
        $registration = $this->postJson($root.'/android/verifikasi', $this->registration($root))->assertOk()->json();
        $session = $registration['session'];
        $this->loginAs($school->proctor)->post('/pengawasan/'.$exam->id.'/perangkat', [
            'session' => $session, 'fingerprint' => $registration['fingerprint'], 'reason' => 'Perangkat sesuai', 'confirm' => 1,
        ])->assertSessionHasNoErrors();
        $start = $root.'/mulai';
        $post = ['rules' => 1];
        $id = $this->loginAs($school->student)->postJson($start, $post, $this->headers($session, $start, $post))->assertOk()->json('attempt');
        $shell = '/siswa/ujian/'.$id;
        $this->get($shell)->assertOk()->assertDontSee('data-receipt-attempt', false);
        $submit = $shell.'/kumpulkan';
        $body = ['confirm' => true];
        $result = $this->postJson($submit, $body, $this->headers($session, $submit, $body, $id))->assertOk()->assertJsonPath('status', 'SUBMITTED');
        $this->get($shell)->assertOk()->assertSee('data-receipt-attempt="'.$id.'"', false)
            ->assertSee('data-status="SUBMITTED"', false)->assertSee($result->json('receipt'))->assertDontSee('data-session')
            ->assertDontSee('Pembahasan rahasia')->assertDontSee($session)->assertDontSee('answer-input');
        $this->postJson($shell.'/soal', [], $this->headers($session, $shell.'/soal', [], $id))->assertGone();
        $this->travel(16)->minutes();
        $this->get($shell)->assertForbidden();
    }

    public function test_strict_cannot_use_supervision_or_untrusted_chains(): void
    {
        $s = $this->school();
        $exam = $this->exam($s, [$this->createQuestion($s)], ['mode' => 'STRICT']);
        $root = '/siswa/jadwal/'.$exam->id;
        $this->loginAs($s->student)->postJson($root.'/android/tantangan', ['kind' => 'supervised'])->assertForbidden();
        $this->postJson($root.'/android/tantangan', ['kind' => 'attested'])->assertStatus(503);
        $this->installTestTrust('not-a-root');
        $data = $this->registration($root, 'attested');
        $this->postJson($root.'/android/verifikasi', $data)->assertForbidden();
        $data = $this->registration($root, 'attested');
        $data['certificate_chain'] = ['not-certificate', 'not-root'];
        $this->postJson($root.'/android/verifikasi', $data)->assertForbidden();
        $data = $this->registration($root, 'attested');
        $data['version'] = 1;
        $this->postJson($root.'/android/verifikasi', $data)->assertForbidden();
        $this->assertDatabaseCount('client_sessions', 0);
        $this->assertDatabaseCount('exam_attempts', 0);
    }

    public function test_supervised_registration_requires_proof_and_fresh_session(): void
    {
        $s = $this->school();
        $exam = $this->exam($s, [$this->createQuestion($s)], ['mode' => 'COMPATIBILITY']);
        $path = '/siswa/jadwal/'.$exam->id;
        $this->loginAs($s->student);
        $v = $this->registration($path);
        $v['signature'] = $this->sign('different');
        $this->postJson($path.'/android/verifikasi', $v)->assertForbidden();
        $v = $this->registration($path);
        $this->travel(105)->seconds();
        $this->postJson($path.'/android/verifikasi', $v)->assertForbidden();
        $v = $this->registration($path);
        $this->sessionIds[$s->student->id] = Str::random(40);
        $this->loginAs($s->student)->postJson($path.'/android/verifikasi', $v)->assertForbidden();
        config(['exam.android.supervised' => false]);
        $this->postJson($path.'/android/tantangan', ['kind' => 'supervised'])->assertForbidden();
        $this->assertDatabaseCount('client_sessions', 0);
    }

    private function installTestTrust(string $fingerprint, array $revoked = []): void
    {
        DB::table('android_trust')->updateOrInsert(['id' => 1], ['roots' => json_encode([$fingerprint]), 'revoked' => json_encode($revoked),
            'updated_at' => now(), 'valid_until' => now()->addHour(), 'unsupported' => 0]);
    }

    /** Sertifikat sintetis untuk parser dan jalur X.509 di basis data uji. Tidak membuktikan perangkat nyata. */
    public function test_certificate_path_server_challenge_application_and_revocation(): void
    {
        $challenge = random_bytes(32);
        $extension = $this->description($challenge);
        $temp = tempnam(sys_get_temp_dir(), 'cbt-test-');
        file_put_contents($temp, "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign,cRLSign\n[app]\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\n1.3.6.1.4.1.11129.2.1.17=DER:".bin2hex($extension)."\n");
        try {
            $ca = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $options = ['config' => $temp, 'digest_alg' => 'sha256'];
            $csr = openssl_csr_new(['commonName' => 'Isolated test root'], $ca, $options);
            $root = openssl_csr_sign($csr, null, $ca, 1, $options + ['x509_extensions' => 'ca'], 1);
            $req = openssl_csr_new(['commonName' => 'Protocol test'], $this->key, $options);
            $cert = openssl_csr_sign($req, $root, $ca, 1, $options + ['x509_extensions' => 'app'], 43);
            $this->assertNotFalse($cert);
            openssl_x509_export($cert, $leafPem);
            openssl_x509_export($root, $rootPem);
            $fingerprint = openssl_x509_fingerprint($root, 'sha256');
            $clean = fn ($pem) => preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem);
            $chain = [$clean($leafPem), $clean($rootPem)];
            $key = app(Proof::class)->publicKey($this->spki);
            $verifier = app(Attestation::class);
            $this->installTestTrust($fingerprint);
            $proof = $verifier->verify($chain, $challenge, $key);
            $this->assertSame('TEE', $proof['attestation']);
            $this->assertSame(2, $proof['version']);
            $this->assertSame('verified', $proof['boot']);
            foreach (['revoked', 'package', 'signature', 'version', 'nonce', 'issuer', 'trailing'] as $fault) {
                $this->installTestTrust($fault === 'issuer' ? 'other' : $fingerprint, $fault === 'revoked' ? ['2b'] : []);
                config(['exam.android.package' => $fault === 'package' ? 'other' : 'id.schoolcbt.exam',
                    'exam.android.certificates' => $fault === 'signature' ? [] : [hash('sha256', 'synthetic-test-app')],
                    'exam.android.minimum' => $fault === 'version' ? 3 : 2]);
                try {
                    $verifier->verify($fault === 'trailing' ? [...$chain, $chain[1]] : $chain, $fault === 'nonce' ? random_bytes(32) : $challenge, $key);
                    $this->fail('Bukti tidak sah diterima untuk '.$fault);
                } catch (Rejected $e) {
                    $this->assertNotEmpty($e->getMessage());
                }
            }
        } finally {
            @unlink($temp);
        }
    }

    private function description(string $challenge): string
    {
        $value = fn ($tag, $b) => hex2bin($tag).(strlen($b) < 128 ? chr(strlen($b)) : "\x81".chr(strlen($b))).$b;
        $seq = fn ($b) => $value('30',$b);
        $oct = fn ($b) => $value('04',$b);
        $app = $seq($value('31',$seq($oct('id.schoolcbt.exam').hex2bin('020102'))).$value('31',$oct(hash('sha256','synthetic-test-app',true))));
        $boot = $seq($oct('test boot').hex2bin('0101ff0a0100').$oct('test hash'));
        $soft = $seq($value('bf8545',$oct($app)));
        $hard = $seq(hex2bin('a1053103020102a203020103bf853e03020100').$value('bf8540',$boot));

        return $seq(hex2bin('0201040a01010201290a0101').$oct($challenge).$oct('').$soft.$hard);
    }
}
