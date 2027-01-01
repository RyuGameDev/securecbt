<?php

namespace App\Http\Controllers;

use App\Services\Media\MediaMaintenance;
use App\Services\Media\MediaStore;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class SystemController extends Controller
{
    public function index(Request $r, MediaStore $store)
    {
        $required = ['curl', 'ctype', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'iconv', 'intl', 'mbstring', 'openssl', 'pcre', 'pdo_mysql',
            'session', 'sodium', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];
        $missing = array_diff($required, get_loaded_extensions());
        $cron = DB::table('system_settings')->where('name', 'cron_at')->value('value');
        $disk = Storage::disk('local');
        $directory = $disk->path('');
        $probe = 'health/'.Str::uuid();
        $written = $disk->put($probe, 'ok') && $disk->get($probe) === 'ok' && $disk->delete($probe);
        $db = DB::selectOne('SELECT VERSION() as version');
        $migrations = app('migrator');
        $pending = count(array_diff(array_keys($migrations->getMigrationFiles(database_path('migrations'))),
            $migrations->getRepository()->getRan()));
        $free = @disk_free_space($directory);
        $total = @disk_total_space($directory);
        $provider = config('media.disk');
        $connected = Cache::remember('system:media:'.$provider, 60, function () use ($store, $provider) {
            try {
                return $store->driver($provider)->healthy();
            } catch (Throwable) {
                return false;
            }
        });
        $trust = DB::table('android_trust')->where('id', 1)->first();
        $count = $disk->files('media-cache');
        $sizes = DB::table('media_files')->selectRaw('disk, COUNT(*) as n, SUM(size) as bytes')->groupBy('disk')->get();
        $checks = [
            ['Aplikasi', config('school.version').' · Laravel '.app()->version(), true],
            ['PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.4.0', '>=')],
            ['Ekstensi PHP', $missing ? 'Kurang '.implode(', ', $missing) : 'Semua tersedia', ! $missing],
            ['MySQL', $db->version, true],
            ['Migrasi', $pending.' belum dijalankan', $pending === 0],
            ['Penyimpanan privat', $written ? 'Dapat dibaca dan ditulis' : 'Periksa izin', $written],
            ['Disk server', $total && $free !== false ? number_format(($total - $free) / $total * 100, 1, ',', '.').'% terpakai · '.number_format($free / 1073741824, 1, ',', '.').' GB bebas' : 'Tidak dilaporkan hosting', $free === false || $free > 268435456],
            ['Cron terakhir', $cron ?? 'Belum ada', $cron && now()->subMinutes(3)->lte($cron)],
            ['Penyedia media', $provider.' · '.($connected ? 'Tersedia' : 'Periksa konfigurasi atau jaringan'), $connected],
            ['Cache gambar', count($count).' gambar · '.(config('media.cache') ? 'diizinkan' : 'nonaktif'), $provider !== 'telegram' || config('media.cache')],
            ['HTTPS', $r->isSecure() ? 'Aktif' : 'Tidak aktif', $r->isSecure()],
            ['Sesi', config('session.driver').' · '.(config('session.encrypt') ? 'terenkripsi' : 'tanpa enkripsi'), config('session.driver') === 'database' && config('session.encrypt') && config('session.secure')],
            ['Retensi log', config('privacy.hold') ? 'Ditahan' : (config('privacy.automatic') ? 'Otomatis · audit '.config('privacy.audit_days').' hari · kejadian arsip '.config('privacy.security_days').' hari' : 'Manual · periksa jadwal sekolah'), config('privacy.automatic') && ! config('privacy.hold')],
            ['Mode debug', config('app.debug') ? 'Aktif' : 'Nonaktif', ! config('app.debug')],
        ];
        if (config('exam.android.enabled')) {
            $checks[] = ['Persetujuan Android', count(config('exam.android.certificates')).' sertifikat', config('exam.android.package') && (bool) config('exam.android.certificates')];
            $checks[] = ['Kepercayaan Android', $trust ? 'Hingga '.$trust->valid_until.' · '.$trust->unsupported.' akar tidak didukung' : 'Belum diperbarui', $trust && now()->lt($trust->valid_until)];
        }
        if (config('exam.seb')) {
            $n = DB::table('seb_profiles')->where('active', 1)->count();
            $checks[] = ['Safe Exam Browser', $n.' profil aktif', $n > 0];
        }

        return view('admin.system', compact('checks', 'sizes'));
    }

    public function run(Request $r, MediaMaintenance $service)
    {
        $action = $r->validate(['action' => 'required|in:warm,cleanup'])['action'];
        try {
            $n = $action === 'warm' ? $service->warm(null, 2) : $service->cleanup(7);
            Audit::record('sistem.'.$action, null, ['count' => $n]);

            return back()->with('notice', 'Operasi berhasil. '.$n.' gambar diproses.');
        } catch (Throwable) {
            return back()->with('warning','Penyimpanan tidak dapat diproses. Periksa konfigurasi, izin dan koneksi.');
        }
    }
}
