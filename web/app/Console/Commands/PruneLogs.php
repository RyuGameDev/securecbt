<?php

namespace App\Console\Commands;

use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneLogs extends Command
{
    protected $signature = 'cbt:retention {--apply : Laksanakan penghapusan terbatas sesuai kebijakan sekolah} {--limit=1000 : Maksimum per jenis log}';

    protected $description = 'Simulasikan atau jalankan retensi log audit dan kejadian ujian yang telah diarsipkan';

    public function handle(): int
    {
        $execute = $this->option('apply');
        if ($execute && config('privacy.hold')) {
            $this->error('Penghapusan ditahan oleh PRIVACY_RETENTION_HOLD.');

            return self::FAILURE;
        }
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $this->info($execute ? 'Retensi sesuai kebijakan sekolah.' : 'Simulasi. Tidak ada baris yang dihapus.');
        $queries = [
            'audit_logs' => DB::table('audit_logs')->where('created_at', '<', now()->subDays(config('privacy.audit_days'))),
            'security_events' => DB::table('security_events')->where('created_at', '<', now()->subDays(config('privacy.security_days')))
                ->whereIn('exam_attempt_id', DB::table('exam_attempts as a')->join('exams as e', 'e.id', '=', 'a.exam_id')
                    ->whereNull('a.active')->where('e.state', 'archived')->select('a.id')),
        ];
        foreach ($queries as $name => $query) {
            $amount = DB::transaction(function () use ($query, $name, $limit, $execute) {
                $ids = $query->orderBy('created_at')->orderBy('id')->limit($limit)->when($execute, fn ($q) => $q->lockForUpdate())->pluck('id');
                if (! $execute || $ids->isEmpty()) {
                    return $ids->count();
                }
                $deleted = DB::table($name)->whereIn('id', $ids)->delete();
                Audit::record('retensi.log', null, ['kind' => $name, 'count' => $deleted]);

                return $deleted;
            }, 3);
            $this->line("$name · $amount baris");
        }

        return self::SUCCESS;
    }
}
