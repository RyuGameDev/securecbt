<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\SebProfile;
use App\Services\Seb\Keys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ClientAccess
{
    public function __construct(private SecurityFloor $floor) {}

    public function binding(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), config('app.key'));
    }

    public function start(Request $request, Exam $exam): array
    {
        $this->floor->validate($exam->mode);
        $binding = $this->binding($request);
        if ($exam->mode === 'PRACTICE' && config('exam.allow_browser')) {
            return ['client' => 'browser', 'client_version' => null, 'client_session_id' => null, 'binding' => $binding];
        }
        $id = $request->attributes->get('android_verified') ?? $request->attributes->get('seb_verified');
        abort_unless($id, 403, 'Ujian ini memerlukan klien terverifikasi.');
        $session = $this->session($request, $id, $exam->id, null, true);
        if ($session->client === 'seb') {
            $this->seb($session);
        } else {
            $this->android($session, $exam->mode);
        }

        return ['client' => $session->client, 'client_version' => $session->version, 'client_session_id' => $session->id, 'binding' => $binding];
    }

    public function bind(ExamAttempt $a): void
    {
        if (! $a->client_session_id) {
            return;
        }
        $rows = DB::table('client_sessions')->where('id', $a->client_session_id)->whereNull('exam_attempt_id')
            ->whereNull('revoked_at')->where('expires_at', '>', now())
            ->update(['exam_attempt_id' => $a->id, 'expires_at' => now()->addMinutes(15)]);
        abort_unless($rows === 1, 403);
    }

    public function verify(Request $request, ExamAttempt $attempt, string $action = 'start'): void
    {
        abort_unless(hash_equals($attempt->binding, $this->binding($request)), 409, 'Percobaan terikat pada sesi lain. Hubungi pengawas.');
        $mode = $attempt->policy['mode'];
        abort_unless(isset($this->floor->choices()[$mode]), 403);
        if ($attempt->client === 'browser') {
            abort_unless($mode === 'PRACTICE' && config('exam.allow_browser'), 403);

            return;
        }
        abort_unless($attempt->client_session_id, 403);
        $session = $this->session($request, $attempt->client_session_id, $attempt->exam_id, $attempt->id);
        abort_unless($session->client === $attempt->client, 403);
        if ($session->client === 'seb') {
            $this->seb($session);
            if ($action === 'shell') {
                $request->attributes->set('seb_page', app(Keys::class)->page($session));
            }
        } else {
            $this->android($session, $mode);
        }
        // GET /ujian/{id} hanya kerangka kosong. Setiap data ujian termasuk gambar memerlukan bukti.
        if ($action !== 'shell') {
            abort_unless(hash_equals($session->id, (string) $request->attributes->get($session->client.'_verified')), 403);
        }
        if ($action === 'heartbeat' && now()->addMinutes(10)->gte($session->expires_at)) {
            DB::table('client_sessions')->where('id', $session->id)->whereNull('revoked_at')->update(['expires_at' => now()->addMinutes(15)]);
        }
    }

    private function session(Request $r, string $id, int $exam, ?int $attempt, bool $lock = false): object
    {
        $session = DB::table('client_sessions')->where(['id' => $id, 'exam_id' => $exam, 'user_id' => $r->user()->id, 'exam_attempt_id' => $attempt])
            ->whereNotNull('approved_at')->whereNull('revoked_at')->where('expires_at', '>', now())->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($session && hash_equals($session->binding, $this->binding($r)), 403, 'Kredensial klien tidak sesuai atau sudah berakhir.');

        return $session;
    }

    private function seb(object $session): void
    {
        abort_unless(config('exam.seb') && in_array($session->kind, ['seb_js', 'seb_headers'], true) &&
            SebProfile::forExam($session->exam_id)->whereKey($session->seb_profile_id)->exists(), 403);
    }

    private function android(object $session, string $mode): void
    {
        abort_unless(config('exam.android.enabled') && $session->client === 'android' && ($session->exam_attempt_id || (int) $session->version >= config('exam.android.minimum')), 403);
        if ($session->kind === 'supervised') {
            abort_unless($mode === 'COMPATIBILITY' && config('exam.android.supervised') && $session->approved_by, 403);

            return;
        }
        $claims = json_decode($session->capabilities, true, 8, JSON_THROW_ON_ERROR);
        abort_unless($session->kind === 'attested' && ! empty($claims['signers']) && $claims['package'] === config('exam.android.package') &&
            ! array_diff($claims['signers'],config('exam.android.certificates')), 403);
    }
}
