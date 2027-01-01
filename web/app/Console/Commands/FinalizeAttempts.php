<?php

namespace App\Console\Commands;

use App\Services\Exams\Finalizer;
use Illuminate\Console\Command;

class FinalizeAttempts extends Command
{
    protected $signature = 'cbt:finalize';

    protected $description = 'Kumpulkan jawaban tersimpan pada percobaan yang melewati tenggat.';

    public function handle(Finalizer $finalizer): int
    {
        $this->info('Percobaan yang ditutup: '.$finalizer->due(limit: 500));

        return self::SUCCESS;
    }
}
