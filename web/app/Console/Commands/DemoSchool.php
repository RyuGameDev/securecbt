<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class DemoSchool extends Command
{
    protected $signature = 'cbt:demo {--json : Kredensial sekali tampil untuk tes lokal} {--load : Buat 500 peserta khusus basis data berakhiran _load_test}';

    protected $description = 'Isi instalasi demo lokal kosong dengan sekolah sintetis';

    public function handle(DemoSeeder $demo): int
    {
        try {
            $accounts = $demo->populate((bool) $this->option('load'));
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->output->writeln(json_encode($accounts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
        } else {
            $this->warn('Khusus simulasi lokal. Catat kata sandi acak ini di tempat privat. Jangan masukkan ke repositori.');
            $this->table(['Peran', 'Nama pengguna', 'Kata sandi'], collect($accounts)->only(['developer', 'guru', 'pengawas', 'siswa'])
                ->map(fn ($credentials, $role) => [$role, $credentials['username'], $credentials['password']])->values()->all());
        }

        return self::SUCCESS;
    }
}
