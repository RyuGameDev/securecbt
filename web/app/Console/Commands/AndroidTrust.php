<?php

namespace App\Console\Commands;

use App\Services\Android\GoogleTrust;
use Illuminate\Console\Command;
use Throwable;

final class AndroidTrust extends Command
{
    protected $signature = 'cbt:android-trust';

    protected $description = 'Perbarui akar resmi dan daftar pencabutan attestasi Android';

    public function handle(GoogleTrust $trust): int
    {
        try {
            [$roots,$revoked,$unsupported,$ttl] = $trust->refresh();
            $this->info("Aktif $roots akar, $revoked entri pencabutan, $unsupported akar tidak didukung OpenSSL. Berlaku $ttl detik.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Pembaruan daftar kepercayaan gagal. Periksa HTTPS keluar, CA server dan format respons resmi. '.class_basename($e));

            return self::FAILURE;
        }
    }
}
