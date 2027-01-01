<?php

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use App\Services\Grading\Gradebook;
use App\Services\Security\Incidents;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

final class Finalizer
{
    /** Panggil hanya di dalam transaksi yang sudah mengunci baris percobaan. */
    public function finish(ExamAttempt $attempt, bool $expired): void
    {
        if (! in_array($attempt->status, ExamAttempt::RUNNING, true)) {
            return;
        }
        if (! $expired) {
            abort_unless($attempt->status === 'IN_PROGRESS', 423);
        }
        $attempt->update([
            'status' => $expired ? 'EXPIRED' : 'SUBMITTED', 'active' => null,
            'submitted_at' => $expired ? $attempt->deadline : now(), 'grade_status' => 'pending',
        ]);
        if ($attempt->lock_generation > 0) {
            app(Incidents::class)->revoke($attempt);
        }
        app(Gradebook::class)->automatic($attempt);
        Audit::record($expired ? 'ujian.waktu_habis' : 'ujian.dikumpulkan', $attempt->id, ['exam' => $attempt->exam_id]);
    }

    public function due(?int $userId = null, ?int $examId = null, int $limit = 200): int
    {
        $ids = ExamAttempt::whereIn('status', ExamAttempt::RUNNING)->where('deadline', '<=', now())
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->when($examId, fn ($q) => $q->where('exam_id', $examId))
            ->orderBy('deadline')->limit($limit)->pluck('id');
        $count = 0;
        foreach ($ids as $id) {
            $count += DB::transaction(function () use ($id) {
                $attempt = ExamAttempt::whereKey($id)->lockForUpdate()->first();
                if (! $attempt || ! in_array($attempt->status, ExamAttempt::RUNNING, true) || now()->lt($attempt->deadline)) {
                    return 0;
                }
                $this->finish($attempt, true);

                return 1;
            }, 3);
        }

        return $count;
    }
}
