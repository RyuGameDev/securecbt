<?php

namespace App\Services\Grading;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class Gradebook
{
    public function __construct(private Scorer $scorer) {}

    /** Baris percobaan dikunci oleh Finalizer atau regrade selama transaksi. */
    public function automatic(ExamAttempt $attempt, ?User $actor = null, ?string $reason = null): void
    {
        $rows = DB::table('attempt_questions as q')->join('question_versions as v', 'v.id', '=', 'q.question_version_id')
            ->leftJoin('attempt_answers as a', 'a.attempt_question_id', '=', 'q.id')->where('q.exam_attempt_id', $attempt->id)
            ->get(['q.id', 'q.weight', 'q.points', 'v.kind', 'v.key_data', 'a.value', DB::raw('JSON_LENGTH(v.options) as option_count')]);
        $before = $attempt->score;
        $changes = [];
        foreach ($rows as $row) {
            if ($row->kind === 'essay') {
                continue;
            }
            $key = json_decode($row->key_data, true, flags: JSON_THROW_ON_ERROR);
            $key['option_count'] = (int) $row->option_count;
            $value = $row->value === null ? null : json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $points = $this->scorer->points($row->kind, $key, $value, (float) $row->weight);
            if ($row->points !== null && (float) $row->points === $points) {
                continue;
            }
            $changes[] = ['id' => $row->id, 'old' => $row->points, 'new' => $points];
        }
        // Batasi jumlah kueri ketika seluruh kelas mengumpulkan bersamaan.
        if ($changes) {
            $values = [];
            foreach ($changes as $change) {
                array_push($values, $change['id'], $change['new']);
            }
            $cases = str_repeat(' WHEN ? THEN ? ', count($changes));
            $placeholders = implode(',', array_fill(0, count($changes), '?'));
            DB::update("UPDATE attempt_questions SET points=CASE id $cases ELSE points END, graded_at=? WHERE exam_attempt_id=? AND id IN ($placeholders)",
                [...$values, now(), $attempt->id, ...array_column($changes, 'id')]);
        }
        $this->sum($attempt, $actor !== null);
        if ($actor) {
            foreach ($changes ?: [['id' => null, 'old' => null, 'new' => null]] as $change) {
                $this->revision($attempt, $actor, 'hitung ulang', $reason, $before, $change['id'], $change['old'], $change['new']);
            }
            Audit::record('nilai.hitung_ulang', $attempt->id, ['count' => count($changes), 'from' => $before, 'to' => $attempt->score]);
        }
    }

    private function sum(ExamAttempt $attempt, bool $revision): void
    {
        $sum = DB::table('attempt_questions as q')->join('question_versions as v', 'q.question_version_id', '=', 'v.id')
            ->where('q.exam_attempt_id', $attempt->id)
            ->selectRaw("SUM(q.weight) AS total, SUM(q.points IS NULL) AS pending,
                SUM(IF(v.kind='essay',COALESCE(q.points,0),0)) AS essay,
                SUM(IF(v.kind!='essay',COALESCE(q.points,0),0)) AS objective")->first();
        if (! $sum || (float) $sum->total <= 0) {
            throw new \LogicException('Bobot ujian tidak valid.');
        }
        $ratio = max(0, min(1, ((float) $sum->objective + (float) $sum->essay) / (float) $sum->total));
        $attempt->update([
            'objective_points' => $sum->objective, 'essay_points' => $sum->essay,
            'score' => $sum->pending ? null : round($ratio * $attempt->policy['max_score'], 2, PHP_ROUND_HALF_UP),
            'grade_status' => $sum->pending ? 'pending' : ($revision ? 'revised' : 'graded'),
            'grade_revision' => $attempt->grade_revision + 1, 'published_at' => null,
        ]);
    }

    public function manual(User $teacher, Exam $exam, int $id, array $data): void
    {
        Gate::forUser($teacher)->authorize('manage', $exam);
        DB::transaction(function () use ($teacher, $exam, $id, $data) {
            $attempt = $this->locked($exam, $id, $data['revision']);
            $row = DB::table('attempt_questions as q')->join('question_versions as v', 'v.id', '=', 'q.question_version_id')
                ->where(['q.exam_attempt_id' => $attempt->id, 'q.id' => $data['item'], 'v.kind' => 'essay'])->first(['q.*']) ?? abort(404);
            $points = round((float) $data['score'], 4, PHP_ROUND_HALF_UP);
            if ($points < 0 || $points > (float) $row->weight) {
                throw ValidationException::withMessages(['score' => 'Poin harus antara 0 dan '.(float) $row->weight.'.']);
            }
            $old = $attempt->score;
            DB::table('attempt_questions')->where('id', $row->id)->update(['points' => $points, 'graded_by' => $teacher->id, 'graded_at' => now(), 'feedback' => $data['feedback'] ?? null]);
            $this->sum($attempt, $row->points !== null || $attempt->published_at !== null);
            $this->revision($attempt, $teacher, 'koreksi esai', $data['reason'], $old, $row->id, $row->points, $points, $row->feedback, $data['feedback'] ?? null);
            Audit::record('nilai.esai', $row->id, ['from' => $row->points, 'to' => $points, 'exam' => $exam->id]);
        }, 3);
    }

    public function regrade(User $teacher, Exam $exam, int $id, int $revision, string $reason): void
    {
        Gate::forUser($teacher)->authorize('manage', $exam);
        DB::transaction(fn () => $this->automatic($this->locked($exam, $id, $revision), $teacher, $reason), 3);
    }

    private function locked(Exam $exam, int $id, int $revision): ExamAttempt
    {
        $attempt = ExamAttempt::where(['exam_id' => $exam->id, 'id' => $id])->whereIn('status', ExamAttempt::FINISHED)->lockForUpdate()->firstOrFail();
        abort_unless($attempt->grade_revision === $revision, 409, 'Nilai telah berubah. Buka ulang halaman koreksi.');

        return $attempt;
    }

    private function revision(ExamAttempt $a, User $actor, string $action, string $reason, ?float $before, ?int $item, ?float $old, ?float $new, ?string $oldText = null, ?string $newText = null): void
    {
        DB::table('grade_revisions')->insert([
            'exam_attempt_id' => $a->id, 'attempt_question_id' => $item, 'user_id' => $actor->id, 'action' => $action,
            'before_points' => $old, 'after_points' => $new, 'before_score' => $before, 'after_score' => $a->score,
            'previous_feedback' => $oldText, 'feedback' => $newText, 'reason' => $reason, 'created_at' => now(),
        ]);
    }

    public function publish(User $teacher, Exam $exam, bool $publish): int
    {
        Gate::forUser($teacher)->authorize('manage', $exam);

        return DB::transaction(function () use ($exam, $publish) {
            $item = Exam::lockForUpdate()->findOrFail($exam->id);
            if ($publish && (! in_array($item->phase(), ['closed', 'archived']) || ExamAttempt::where(['exam_id' => $item->id, 'active' => 1])->exists())) {
                throw ValidationException::withMessages(['publish' => 'Tutup ujian setelah semua peserta selesai sebelum memublikasikan nilai.']);
            }
            $attempts = ExamAttempt::where('exam_id', $item->id)->whereIn('status', ExamAttempt::FINISHED)->whereNotNull('score')
                ->whereIn('grade_status',$publish ? ['graded', 'revised'] : ['published']);
            $count = $attempts->update(['grade_status' => $publish ? 'published' : 'graded', 'published_at' => $publish ? now() : null, 'grade_revision' => DB::raw('grade_revision+1')]);
            Audit::record($publish ? 'nilai.dipublikasikan' : 'nilai.ditahan',$exam->id,['count' => $count]);

            return $count;
        }, 3);
    }
}
