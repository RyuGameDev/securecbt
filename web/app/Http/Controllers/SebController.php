<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\SebProfile;
use App\Services\Exams\ClientAccess;
use App\Services\Exams\SecurityFloor;
use App\Services\Seb\Keys;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class SebController extends Controller
{
    public function __construct(private ClientAccess $clients, private Keys $keys, private SecurityFloor $floor) {}

    public function files(Exam $exam): array
    {
        if (! config('exam.seb') || $exam->mode === 'PRACTICE') {
            return [];
        }

        return SebProfile::forExam($exam->id)->orderBy('platform')->get(['id', 'name', 'platform', 'version'])->map(function ($profile) use ($exam) {
            $url = URL::temporarySignedRoute('seb.file', now()->addMinutes(5), [$exam, $profile]);

            return ['title' => $profile->name.' · '.$profile->platform.' '.$profile->version, 'url' => $url, 'launch' => str_starts_with($url, 'https://') ? 'sebs://'.substr($url, 8) : null];
        })->all();
    }

    public function download(Exam $exam, SebProfile $profile)
    {
        abort_unless(config('exam.seb') && $profile->active && ($profile->exam_id === null || $profile->exam_id === $exam->id) &&
            $exam->state === 'scheduled' && $exam->mode !== 'PRACTICE', 404);
        $binary = Storage::disk('local')->get($profile->path);
        abort_unless($binary && hash_equals(hash('sha256', $binary), $profile->digest), 503);

        return response($binary, 200, ['Content-Type' => 'application/seb', 'Content-Disposition' => 'attachment; filename="konfigurasi-'.$profile->id.'.seb"']);
    }

    public function challenge(Request $r, Exam $exam)
    {
        $this->ensure($exam);
        $id = (string) Str::uuid();
        DB::table('client_challenges')->insert(['id' => $id, 'exam_id' => $exam->id, 'user_id' => $r->user()->id,
            'binding' => $this->clients->binding($r), 'kind' => 'seb', 'challenge' => Str::random(32), 'expires_at' => now()->addMinutes(4)]);

        return redirect()->route('student.exam', [$exam, 'seb' => $id]);
    }

    public function verify(Request $r, Exam $exam)
    {
        $this->ensure($exam);
        $v = $r->validate(['page' => 'required|uuid', 'kind' => 'required|in:seb_headers,seb_js']);
        $id = $v['page'];
        $binding = $this->clients->binding($r);
        $consumed = DB::table('client_challenges')->where(['id' => $id, 'user_id' => $r->user()->id, 'exam_id' => $exam->id,
            'binding' => $binding, 'kind' => 'seb'])->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()]);
        abort_unless($consumed === 1 && $this->keys->requestUrl($r) === route('seb.verify', [$exam, $id]), 403);
        $page = route('student.exam', [$exam, 'seb' => $id]);
        $profile = SebProfile::forExam($exam->id)->get()->first(fn ($p) => $this->keys->matches($r, $p, $v['kind'], $page));
        if (! $profile) {
            Audit::record('klien.verifikasi_gagal', $exam->id, ['client' => 'seb', 'kind' => 'CLIENT_VERIFICATION_FAILED']);
            abort(403, 'Kunci atau versi Safe Exam Browser tidak terdaftar.');
        }
        $session = (string) Str::uuid();
        DB::table('client_sessions')->insert([
            'id' => $session, 'exam_id' => $exam->id, 'user_id' => $r->user()->id, 'client' => 'seb', 'kind' => $v['kind'], 'binding' => $binding,
            'version' => $profile->platform.' '.$profile->version, 'seb_profile_id' => $profile->id, 'created_at' => now(),
            'approved_at' => now(), 'expires_at' => now()->addMinutes(5), 'capabilities' => json_encode(['page' => $id, 'profile' => $profile->id, 'keys' => 'BEK+CK']),
        ]);
        Audit::record('klien.seb', $exam->id, ['version' => $profile->version, 'kind' => $v['kind']]);

        return response()->json(['session' => $session, 'platform' => $profile->platform, 'version' => $profile->version]);
    }

    private function ensure(Exam $exam): void
    {
        Gate::authorize('participate', $exam);
        $this->floor->validate($exam->mode);
        abort_unless(config('exam.seb') && $exam->mode !== 'PRACTICE' && $exam->state === 'scheduled' && SebProfile::forExam($exam->id)->exists(), 403);
    }
}
