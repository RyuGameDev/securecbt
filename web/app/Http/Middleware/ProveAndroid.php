<?php

namespace App\Http\Middleware;

use App\Models\ExamAttempt;
use App\Services\Android\Proof;
use App\Services\Android\Rejected;
use App\Services\Exams\ClientAccess;
use App\Services\Security\Incidents;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProveAndroid
{
    public function __construct(private Proof $proof, private ClientAccess $clients, private Incidents $incidents) {}

    public function handle(Request $r, Closure $next)
    {
        if (! $r->hasHeader('X-CBT-Android')) {
            return $next($r);
        }
        abort_unless($r->user()->has('siswa') && $r->routeIs('attempt.*', 'student.start', 'student.transfer'), 403);
        $id = $r->header('X-CBT-Android');
        $session = null;
        try {
            Rejected::ensure(config('exam.android.enabled') && Str::isUuid($id), 'UNSUPPORTED_CLIENT');
            $session = DB::table('client_sessions')->where(['id' => $id, 'client' => 'android', 'user_id' => $r->user()->id])
                ->whereNull('revoked_at')->whereNotNull('approved_at')->where('expires_at', '>', now())->first();
            Rejected::ensure($session && hash_equals($session->binding, $this->clients->binding($r)), 'SESSION_CONFLICT');
            $this->proof->validateRequest($r, $session);
            $r->attributes->set('android_verified', $session->id);
        } catch (Rejected $e) {
            $event = $e->getMessage();
            $a = $session?->exam_attempt_id ? ExamAttempt::where('client_session_id', $session->id)->find($session->exam_attempt_id) : null;
            if ($a) {
                $this->incidents->record($a, $event, 'high', 'denied');
            }
            Audit::record('klien.ditolak', $a?->id, ['kind' => $event, 'client' => 'android']);

            return response()->json(['message' => 'Bukti perangkat tidak diterima. Periksa sesi bersama pengawas.'], 403);
        }

        return $next($r);
    }
}
