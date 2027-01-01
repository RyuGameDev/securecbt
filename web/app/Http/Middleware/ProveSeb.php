<?php

namespace App\Http\Middleware;

use App\Models\ExamAttempt;
use App\Models\SebProfile;
use App\Services\Exams\ClientAccess;
use App\Services\Seb\Keys;
use App\Services\Security\Incidents;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProveSeb
{
    public function __construct(private ClientAccess $clients, private Keys $keys, private Incidents $incidents) {}

    public function handle(Request $r, Closure $next)
    {
        if (! $r->hasHeader('X-CBT-SEB')) {
            return $next($r);
        }
        $id = (string) $r->header('X-CBT-SEB');
        abort_unless(config('exam.seb') && $r->user()->has('siswa') && $r->isMethod('POST') && $r->getRealMethod() === 'POST' &&
            $r->isJson() && $r->routeIs('attempt.*', 'student.start', 'student.transfer') && Str::isUuid($id) && ! $r->hasHeader('X-CBT-Android'), 403);
        $session = DB::table('client_sessions')->where(['id' => $id, 'client' => 'seb', 'user_id' => $r->user()->id])
            ->whereNull('revoked_at')->whereNotNull('approved_at')->where('expires_at', '>', now())->first();
        abort_unless($session && hash_equals($session->binding, $this->clients->binding($r)) &&
            (int) $r->route('attempt', 0) === (int) $session->exam_attempt_id, 403);
        $profile = SebProfile::forExam($session->exam_id)->find($session->seb_profile_id);
        $nonce = (string) $r->header('X-CBT-Nonce');
        $valid = $profile && $this->keys->matches($r, $profile, $session->kind, $this->keys->page($session));
        $unique = $valid && Str::isUuid($nonce) && DB::table('request_nonces')->insertOrIgnore([
            'client_session_id' => $session->id, 'nonce' => $nonce, 'expires_at' => now()->addMinutes(20),
        ]) === 1;
        if (! $valid || ! $unique) {
            $name = $valid ? 'REQUEST_REPLAY' : 'CLIENT_VERIFICATION_FAILED';
            DB::transaction(function () use ($name, $session, $valid) {
                $a = $session->exam_attempt_id ? ExamAttempt::where('client_session_id', $session->id)->lockForUpdate()->find($session->exam_attempt_id) : null;
                $lock = ! $valid && $a?->status === 'IN_PROGRESS' && now()->lt($a->deadline);
                if ($lock) {
                    $this->incidents->lock($a);
                }
                if ($a) {
                    $this->incidents->record($a, $name, 'high', $lock ? 'locked' : 'denied');
                }
                Audit::record('klien.ditolak', $a?->id, ['kind' => $name, 'client' => 'seb']);
            }, 3);
            abort(403, 'Konfigurasi SEB tidak sesuai. Hubungi pengawas.');
        }
        $r->attributes->set('seb_verified',$session->id);

        return $next($r);
    }
}
