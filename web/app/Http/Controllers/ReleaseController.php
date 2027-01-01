<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

final class ReleaseController extends Controller
{
    public function portal()
    {
        $release = $this->latest();

        return view('download', compact('release'));
    }

    private function latest(): ?object
    {
        if (! config('exam.android.enabled')) {
            return null;
        }

        return DB::table('apk_releases')->whereNotNull('published_at')->whereNull('revoked_at')
            ->where('version_code', '>=', config('exam.android.minimum'))->whereIn('sha256', config('exam.android.releases'))
            ->orderByDesc('version_code')->first();
    }

    public function download(int $release)
    {
        $file = $this->latest();
        abort_unless($file && $file->id === $release, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path) && hash_equals($file->sha256, hash_file('sha256', $disk->path($file->path))), 503);

        return response()->download($disk->path($file->path), 'exam-'.$file->version_code.'.apk',
            ['Content-Type' => 'application/vnd.android.package-archive', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function create(Request $r)
    {
        $v = $r->validate(['version_code' => 'required|integer|min:1|max:2100000000|unique:apk_releases,version_code',
            'version_name' => ['required', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){1,3}$/D'],
            'notes' => 'required|string|min:5|max:3000', 'apk' => 'required|file|max:65536', 'approved' => 'accepted']);
        $file = $r->file('apk');
        $path = $file->getRealPath();
        $hash = hash_file('sha256', $path);
        if (! in_array($hash, config('exam.android.releases'), true) || $v['version_code'] < config('exam.android.minimum') ||
            DB::table('apk_releases')->where('sha256', $hash)->exists()) {
            throw ValidationException::withMessages(['apk' => 'Checksum belum disetujui di server, berkas sudah terdaftar, atau versi terlalu lama.']);
        }
        $zip = new ZipArchive;
        if (strtolower($file->getClientOriginalExtension()) !== 'apk' || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['apk' => 'Pilih berkas APK rilis yang telah diverifikasi.']);
        }
        try {
            if ($zip->locateName('AndroidManifest.xml') === false || $zip->locateName('classes.dex') === false) {
                throw ValidationException::withMessages(['apk' => 'Struktur berkas APK tidak valid.']);
            }
        } finally {
            $zip->close();
        }
        $location = Storage::disk('local')->putFileAs('apk', $file, Str::uuid().'.apk');
        abort_unless($location, 503);
        try {
            DB::transaction(function () use ($r, $v, $hash, $location, $file) {
                $id = DB::table('apk_releases')->insertGetId(['user_id' => $r->user()->id, 'version_code' => $v['version_code'],
                    'version_name' => $v['version_name'], 'sha256' => $hash, 'size' => $file->getSize(), 'path' => $location,
                    'notes' => $v['notes'], 'created_at' => now()]);
                Audit::record('apk.unggah', $id, ['version' => $v['version_code']]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($location);
            throw $e;
        }

        return back()->with('notice', 'Rilis tersimpan. Periksa versi dan checksum sebelum menerbitkannya.');
    }

    public function publish(Request $r, int $release)
    {
        $v = $r->validate(['action' => 'required|in:publish,revoke']);
        DB::transaction(function () use ($v, $release) {
            $file = DB::table('apk_releases')->where('id', $release)->lockForUpdate()->firstOrFail();
            if ($v['action'] === 'publish') {
                $disk = Storage::disk('local');
                abort_unless(config('exam.android.enabled') && config('exam.android.package') && config('exam.android.certificates') &&
                    $file->version_code >= config('exam.android.minimum') && in_array($file->sha256, config('exam.android.releases'), true)
                    && $disk->exists($file->path) && hash_equals($file->sha256, hash_file('sha256', $disk->path($file->path))), 409,
                    'Konfigurasi atau integritas APK tidak memenuhi syarat.');
                DB::table('apk_releases')->whereNull('revoked_at')->whereNotNull('published_at')->update(['revoked_at' => now()]);
                DB::table('apk_releases')->where('id', $release)->update(['published_at' => now(), 'revoked_at' => null]);
            } else {
                DB::table('apk_releases')->where('id', $release)->update(['revoked_at' => now()]);
            }
            Audit::record('apk.'.$v['action'], $file->id, ['version' => $file->version_code]);
        }, 3);

        return back()->with('notice','Status publikasi APK diperbarui.');
    }
}
