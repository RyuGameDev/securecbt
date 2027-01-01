<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\SebProfile;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SebProfileController extends Controller
{
    public function index()
    {
        $profiles = SebProfile::orderByDesc('id')->paginate(25);
        $exams = Exam::whereIn('state', ['draft', 'scheduled'])->where('mode', '!=', 'PRACTICE')->orderByDesc('starts_at')
            ->get(['id', 'title', 'starts_at'])->mapWithKeys(fn ($exam) => [$exam->id => $exam->title.' · '.$exam->starts_at->format('d/m/Y H:i')]);
        $quit = old('quit_key', (string) Str::uuid());
        if (! is_string($quit) || ! Str::isUuid($quit)) {
            $quit = (string) Str::uuid();
        }
        $releases = DB::table('apk_releases')->orderByDesc('version_code')->simplePaginate(10, ['id', 'version_name', 'version_code', 'sha256', 'size', 'published_at', 'revoked_at'], 'apk_page');

        return view('admin.distribution', compact('profiles', 'exams', 'quit', 'releases'));
    }

    public function create(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:96', 'platform' => 'required|in:iOS,macOS,Windows',
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){1,4}$/D'],
            'exam_id' => 'nullable|integer', 'bek' => 'required|string|size:64', 'ck' => 'required|string|size:64|different:bek',
            'quit_key' => 'required|uuid', 'profile' => 'required|file|max:2048', 'confirmed' => 'accepted',
        ]);
        foreach (['bek', 'ck'] as $k) {
            if (! ctype_xdigit($v[$k])) {
                throw ValidationException::withMessages([$k => 'Gunakan tepat 64 karakter heksadesimal.']);
            }
        }
        if (! empty($v['exam_id']) && ! Exam::whereIn('state', ['draft', 'scheduled'])->where('mode', '!=', 'PRACTICE')->whereKey($v['exam_id'])->exists()) {
            throw ValidationException::withMessages(['exam_id' => 'Pilih ujian aman yang masih aktif.']);
        }
        $file = $r->file('profile');
        $binary = file_get_contents($file->getRealPath());
        $contents = @gzdecode($binary, 4 * 1024 * 1024);
        if (strtolower($file->getClientOriginalExtension()) !== 'seb' || ! $contents || strlen($contents) < 48 ||
            ! in_array(substr($contents, 0, 4), ['pswd', 'pkhs', 'phsk'], true)) {
            throw ValidationException::withMessages(['profile' => 'Gunakan berkas .seb ujian terenkripsi dari alat resmi. Konfigurasi klien permanen dan berkas tanpa enkripsi tidak diterima.']);
        }
        $digest = hash('sha256', $binary);
        if (SebProfile::where(['digest' => $digest, 'version' => $v['version'], 'platform' => $v['platform'], 'exam_id' => $v['exam_id'] ?? null])->exists()) {
            throw ValidationException::withMessages(['profile' => 'Konfigurasi dan versi tersebut telah terdaftar.']);
        }
        $path = 'seb/'.Str::uuid().'.seb';
        abort_unless(Storage::disk('local')->put($path, $binary), 503);
        try {
            DB::transaction(function () use ($r, $v, $digest, $path) {
                $profile = SebProfile::create(['name' => $v['name'], 'platform' => $v['platform'], 'version' => $v['version'], 'user_id' => $r->user()->id,
                    'path' => $path, 'digest' => $digest, 'exam_id' => $v['exam_id'] ?? null, 'bek' => strtolower($v['bek']), 'ck' => strtolower($v['ck']),
                    'quit_key' => $v['quit_key'], 'active' => true]);
                Audit::record('seb.ditambahkan', $profile->id, ['version' => $v['version'], 'kind' => $v['platform']]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('notice', 'Profil SEB ditambahkan. Uji setiap platform sebelum menjadwalkan kegiatan.');
    }

    public function change(Request $r, SebProfile $profile)
    {
        $r->validate(['active' => 'required|boolean']);
        DB::transaction(function () use ($r, $profile) {
            $item = SebProfile::lockForUpdate()->findOrFail($profile->id);
            $item->update(['active' => $r->boolean('active')]);
            if (! $item->active) {
                DB::table('client_sessions')->where('seb_profile_id', $item->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            Audit::record($item->active ? 'seb.diaktifkan' : 'seb.dicabut', $item->id);
        });

        return back()->with('notice','Daftar konfigurasi SEB diperbarui.');
    }
}
