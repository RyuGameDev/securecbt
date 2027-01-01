<?php

namespace App\Console\Commands;

use App\Services\Media\MediaMaintenance;
use App\Services\Media\MediaStore;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class Media extends Command
{
    protected $signature = 'cbt:media {operation : check, warm, cleanup, backup, migrate} {--exam=} {--to=} {--apply} {--days=7} {--limit=50}';

    protected $description = 'Periksa, siapkan, salin atau migrasikan gambar privat';

    public function handle(MediaMaintenance $service, MediaStore $store): int
    {
        $op = $this->argument('operation');
        $count = 0;
        $failed = 0;
        $limit = max(1, min(10000, (int) $this->option('limit')));
        $target = $this->option('to');
        try {
            if ($op === 'check') {
                if (! $store->driver(config('media.disk'))->healthy()) {
                    throw new \RuntimeException;
                }
                $this->info('Penyedia media dapat dihubungi.');

                return self::SUCCESS;
            }
            if ($op === 'warm') {
                $id = $this->option('exam');
                if ($id && ! DB::table('exams')->where(['id' => $id, 'state' => 'scheduled'])->exists()) {
                    return self::INVALID;
                }
                $count = $service->warm($id ? (int) $id : null, $limit);
            } elseif ($op === 'cleanup') {
                $count = $service->cleanup((int) $this->option('days'));
            } elseif (in_array($op, ['backup', 'migrate'], true)) {
                if ($op === 'backup') {
                    $target = 'local';
                }
                if (! in_array($target, ['local', 'telegram'], true)) {
                    return self::INVALID;
                }
                $source = DB::table('media_files')->where('disk', '!=', $target)->orderBy('id');
                if ($op === 'migrate' && ! $this->option('apply')) {
                    $this->info('Simulasi migrasi. '.$source->count().' gambar. Tambahkan --apply bila telah disetujui.');

                    return self::SUCCESS;
                }
                foreach ($source->cursor() as $file) {
                    try {
                        $service->copy($file, $target, $op === 'migrate');
                        $count++;
                    } catch (Throwable) {
                        $failed++;
                        $this->error('Gagal memverifikasi media '.$file->id);
                    }
                    if ($op === 'migrate' && $count + $failed >= $limit) {
                        break;
                    }
                }
            } else {
                return self::INVALID;
            }
        } catch (Throwable) {
            $this->error('Pemeriksaan media gagal. Periksa izin, koneksi dan konfigurasi penyedia.');

            return self::FAILURE;
        }
        if ($count || $failed) {
            Audit::record('media.'.$op, null, ['count' => $count, 'to' => $target, 'status' => $failed ? 'sebagian' : 'ok']);
        }
        $this->info("Diproses $count gambar. Gagal $failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
