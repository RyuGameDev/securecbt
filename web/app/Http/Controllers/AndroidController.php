<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Android\Attestation;
use App\Services\Android\Proof;
use App\Services\Android\Rejected;
use App\Services\Exams\ClientAccess;
use App\Services\Exams\SecurityFloor;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AndroidController extends Controller
{
    public function __construct(private ClientAccess $clients, private SecurityFloor $floor) {}

    public function info(Request $r)
    {
        abort_unless(config('exam.android.enabled'), 404);

        return response()->json([
            'protocol' => 1, 'origin' => rtrim(config('app.url'), '/'), 'school' => config('school.name'), 'short' => config('school.short'),
            'npsn' => config('school.npsn'), 'logo' => config('school.logo'), 'color' => config('school.primary'),
            'minimum' => config('exam.android.minimum'), 'managed' => config('exam.android.managed'),
        ]);
    }

    public function challenge(Request $r, Exam $exam)
    {
        $kind = $r->validate(['kind' => 'required|in:attested,supervised'])['kind'];
        $this->authorizeMode($exam, $kind);
        if ($kind === 'attested') {
            abort_unless(config('exam.android.certificates') && config('exam.android.package') &&
                DB::table('android_trust')->where('valid_until', '>', now())->exists(), 503, 'Server belum memiliki konfigurasi attestasi yang aktif.');
        }
        $id = (string) Str::uuid();
        $challenge = base64_encode(random_bytes(32));
        DB::table('client_challenges')->insert(['id' => $id, 'exam_id' => $exam->id, 'user_id' => $r->user()->id,
            'binding' => $this->clients->binding($r), 'kind' => $kind, 'challenge' => $challenge, 'expires_at' => now()->addSeconds(100)]);

        return response()->json(['id' => $id, 'challenge' => $challenge, 'kind' => $kind, 'now' => now()->timestamp]);
    }

    public function verify(Request $r, Exam $exam, Proof $proof, Attestation $attestation)
    {
        $v = $r->validate([
            'id' => 'required|uuid', 'public_key' => 'required|string|max:512', 'signature' => 'required|string|max:128',
            'certificate_chain' => 'present|array|list|max:8', 'certificate_chain.*' => 'required|string|max:24576',
            'version' => 'required|integer|min:1|max:2147483647',
        ]);
        $challenge = DB::transaction(function () use ($r, $v, $exam) {
            $row = DB::table('client_challenges')->where(['id' => $v['id'], 'user_id' => $r->user()->id, 'exam_id' => $exam->id])
                ->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($row && hash_equals($row->binding, $this->clients->binding($r)), 403);
            DB::table('client_challenges')->where('id', $row->id)->update(['used_at' => now()]);

            return $row;
        });
        $kind = $challenge->kind;
        $this->authorizeMode($exam, $kind);
        try {
            $key = $proof->publicKey($v['public_key']);
            $nonce = base64_decode($challenge->challenge, true);
            $proof->verify($key, $nonce, $v['signature']);
            Rejected::ensure((int) $v['version'] >= config('exam.android.minimum'), 'APK_VERSION_REJECTED');
            if ($kind === 'attested') {
                $capabilities = $attestation->verify($v['certificate_chain'], $nonce, $key);
                Rejected::ensure($capabilities['version'] === (int) $v['version'], 'APK_VERSION_REJECTED');
            } else {
                Rejected::ensure(! $v['certificate_chain']);
                $capabilities = ['attestation' => 'none', 'boot' => 'unknown', 'signers' => [], 'version_evidence' => 'reported'];
            }
        } catch (Rejected $e) {
            Audit::record('klien.verifikasi_gagal', $exam->id, ['kind' => $e->getMessage(), 'client' => 'android']);
            abort(403, 'Sertifikat, versi atau tanda tangan perangkat tidak dapat diverifikasi.');
        }
        $session = (string) Str::uuid();
        $fingerprint = hash('sha256', base64_decode($v['public_key'], true));
        DB::table('client_sessions')->insert(['id' => $session, 'exam_id' => $exam->id, 'user_id' => $r->user()->id, 'binding' => $challenge->binding,
            'client' => 'android', 'kind' => $kind, 'version' => (string) $v['version'], 'public_key' => $key, 'fingerprint' => $fingerprint,
            'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR), 'created_at' => now(), 'expires_at' => now()->addMinutes(5),
            'approved_at' => $kind === 'attested' ? now() : null]);
        Audit::record('klien.kunci_didaftarkan', $exam->id, ['client' => 'android', 'kind' => $kind, 'version' => (int) $v['version']]);

        return response()->json(['session' => $session, 'now' => now()->timestamp, 'pending' => $kind === 'supervised', 'fingerprint' => substr($fingerprint, 0, 12)]);
    }

    public function status(Request $r, Exam $exam)
    {
        Gate::authorize('participate', $exam);
        $id = $r->validate(['session' => 'required|uuid'])['session'];
        $item = DB::table('client_sessions')->where(['id' => $id, 'user_id' => $r->user()->id, 'exam_id' => $exam->id,
            'client' => 'android', 'binding' => $this->clients->binding($r)])->whereNull('revoked_at')->where('expires_at', '>', now())->firstOrFail();

        return response()->json(['approved' => $item->approved_at !== null, 'now' => now()->timestamp]);
    }

    public function approve(Request $r, Exam $exam)
    {
        Gate::authorize('supervise', $exam);
        abort_unless(config('exam.android.enabled') && config('exam.android.supervised') && $exam->mode === 'COMPATIBILITY', 403);
        $v = $r->validate(['session' => 'required|uuid', 'fingerprint' => 'required|string|size:12', 'confirm' => 'accepted', 'reason' => 'required|string|min:5|max:500']);
        DB::transaction(function () use ($exam, $r, $v) {
            $exam = Exam::sharedLock()->findOrFail($exam->id);
            Gate::authorize('supervise', $exam);
            $item = DB::table('client_sessions')->where(['id' => $v['session'], 'exam_id' => $exam->id, 'client' => 'android', 'kind' => 'supervised'])
                ->whereNull('revoked_at')->whereNull('approved_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            if (! hash_equals(substr($item->fingerprint, 0, 12), strtolower($v['fingerprint']))) {
                throw ValidationException::withMessages(['fingerprint' => 'Sidik kunci tidak sesuai dengan perangkat.']);
            }
            $participant = DB::table('exam_participants')->where(['exam_id' => $exam->id, 'user_id' => $item->user_id])->firstOrFail();
            DB::table('client_sessions')->where('id', $item->id)->update(['approved_at' => now(), 'approved_by' => $r->user()->id]);
            DB::table('proctor_notes')->insert(['exam_id' => $exam->id, 'exam_participant_id' => $participant->id, 'user_id' => $r->user()->id,
                'action' => 'supervised', 'reason' => $v['reason'], 'created_at' => now()]);
            Audit::record('pengawas.kunci_terbatas', $participant->id, ['exam' => $exam->id, 'client' => 'android']);
        });

        return back()->with('notice', 'Kunci perangkat disetujui untuk satu sesi kompatibilitas.');
    }

    private function authorizeMode(Exam $exam, string $kind): void
    {
        Gate::authorize('participate', $exam);
        $this->floor->validate($exam->mode);
        abort_unless(config('exam.android.enabled') && $exam->state === 'scheduled' && $exam->mode !== 'PRACTICE' &&
            ($kind === 'attested' || ($kind === 'supervised' && $exam->mode === 'COMPATIBILITY' && config('exam.android.supervised'))), 403);
    }
}
