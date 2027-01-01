<?php

namespace App\Services\Grading;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Support\Academics;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Report
{
    public const HEADERS = ['No', 'NIS', 'NISN', 'Nama siswa', 'Kelas', 'Mata pelajaran', 'Nama ujian', 'Jumlah soal', 'Benar penuh', 'Salah', 'Kosong',
        'Parsial', 'Esai terisi', 'Skor objektif', 'Skor esai', 'Nilai akhir', 'Nilai maksimum', 'Ketuntasan', 'Waktu mulai', 'Waktu selesai',
        'Durasi (detik)', 'Status ujian', 'Status nilai', 'Percobaan', 'Tahun ajaran', 'Semester'];

    public function __construct(private Responses $responses) {}

    public function exams(User $teacher, array $filters)
    {
        $scope = Academics::assignments($teacher->id, false)->whereNull('t.archived_at')
            ->when($filters['classroom'] ?? null, fn ($q, $id) => $q->where('t.classroom_id', $id))
            ->when($filters['subject'] ?? null, fn ($q, $id) => $q->where('t.subject_id', $id))
            ->when($filters['year'] ?? null, fn ($q, $id) => $q->where('y.id', $id))
            ->when($filters['semester'] ?? null, fn ($q, $name) => $q->where('s.name', $name));

        return Exam::where('exams.user_id', $teacher->id)->whereIn('teaching_assignment_id', $scope->select('t.id'))
            ->whereNotNull('exams.published_at')
            ->when($filters['exam'] ?? null, fn ($q, $id) => $q->where('exams.id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('starts_at', '>=', $date.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('starts_at', '<=', $date.' 23:59:59'))
            ->join('teaching_assignments as ta', 'ta.id', '=', 'teaching_assignment_id')
            ->join('classrooms as class', 'class.id', '=', 'ta.classroom_id')->join('subjects as sub', 'sub.id', '=', 'ta.subject_id')
            ->join('semesters as sem', 'sem.id', '=', 'ta.semester_id')->join('academic_years as yr', 'yr.id', '=', 'sem.academic_year_id')
            ->select('exams.*', 'class.code as classroom', 'sub.name as subject', 'sem.name as semester', 'yr.name as year')
            ->orderByDesc('starts_at')->orderByDesc('exams.id');
    }

    public function roster(Collection $exams, ?string $status = null): Collection
    {
        $ids = $exams->pluck('id');
        $map = $exams->keyBy('id');
        $attempts = DB::table('exam_attempts')->whereIn('exam_id', $ids)->where('status', '!=', 'INVALIDATED')
            ->select('id', 'exam_participant_id', 'status', 'grade_status', 'objective_points', 'essay_points', 'score', 'sequence', 'started_at', 'submitted_at')
            ->orderByDesc('score')->orderByDesc('sequence')->get()->groupBy('exam_participant_id');
        $stats = DB::table('attempt_questions as q')->join('question_versions as v', 'q.question_version_id', '=', 'v.id')
            ->leftJoin('attempt_answers as a', 'a.attempt_question_id', '=', 'q.id')
            ->whereIn('q.exam_attempt_id', $attempts->map(fn ($list) => $list->first()->id)->values())
            ->groupBy('q.exam_attempt_id')->selectRaw("q.exam_attempt_id,
                SUM(a.value IS NULL) AS blanks,
                SUM(a.value IS NOT NULL AND v.kind='essay') AS essays,
                SUM(a.value IS NOT NULL AND v.kind!='essay' AND q.points=q.weight) AS correct,
                SUM(a.value IS NOT NULL AND v.kind!='essay' AND q.points<=0) AS wrong,
                SUM(a.value IS NOT NULL AND v.kind!='essay' AND q.points>0 AND q.points<q.weight) AS partial")
            ->get()->keyBy('exam_attempt_id');

        return DB::table('exam_participants as p')->join('users as u', 'p.user_id', '=', 'u.id')->whereIn('p.exam_id', $ids)
            ->orderBy('p.exam_id')->orderBy('p.classroom')->orderBy('u.name')->get(['p.*', 'u.name', 'u.nisn'])
            ->map(function ($person) use ($attempts, $stats, $map) {
                $exam = $map[$person->exam_id];
                $list = $attempts->get($person->id, collect());
                $best = $list->first();
                $person->exam = $exam;
                $person->attempt = $best;
                $person->attempts = $list;
                $person->stats = $best && in_array($best->status, ExamAttempt::FINISHED) ? $stats->get($best->id) : null;
                $person->score = $best?->score === null ? null : (float) $best->score;
                $person->result = $person->score === null ? 'Belum dinilai' : ($person->score >= $exam->minimum_score ? 'Tuntas' : 'Perlu remedial');

                return $person;
            })->when($status, fn ($q, $s) => $q->filter(fn ($p) => match ($s) {
                'pass' => $p->result === 'Tuntas','fail' => $p->result === 'Perlu remedial',
                'pending' => $p->attempt?->grade_status === 'pending','absent' => ! $p->attempt,default => true,
            }))->values();
    }

    public function rows(Collection $people): iterable
    {
        foreach ($people as $index => $p) {
            $a = $p->attempt;
            $exam = $p->exam;
            $stats = $p->stats;
            yield [$index + 1, $p->number, $p->nisn, $p->name, $p->classroom, $exam->subject, $exam->title, $exam->question_count,
                $stats ? (int) $stats->correct : null, $stats ? (int) $stats->wrong : null, $stats ? (int) $stats->blanks : null, $stats ? (int) $stats->partial : null, $stats ? (int) $stats->essays : null,
                $a?->objective_points !== null ? (float) $a->objective_points : null,
                $a?->essay_points !== null && $a->grade_status !== 'pending' ? (float) $a->essay_points : null,
                $p->score, $exam->max_score, $p->result, $a?->started_at, $a?->submitted_at,
                $a?->submitted_at ? strtotime($a->submitted_at) - strtotime($a->started_at) : null,
                ExamAttempt::LABELS[$a?->status ?? 'NOT_STARTED'], ExamAttempt::GRADES[$a?->grade_status] ?? '—',
                $a?->sequence, $exam->year, $exam->semester];
        }
    }

    public function summary(Collection $people): array
    {
        // Gabungan ujian dapat menggunakan skala berbeda, sehingga statistik memakai persentase.
        $scores = $people->whereNotNull('score')->map(fn ($p) => 100 * $p->score / $p->exam->max_score);
        $n = $scores->count();
        $stats = [
            'Peserta terdaftar' => $people->count(), 'Hadir' => $people->whereNotNull('attendance_at')->count(),
            'Sudah selesai' => $people->filter(fn ($p) => in_array($p->attempt?->status, ExamAttempt::FINISHED))->count(),
            'Belum mengikuti' => $people->whereNull('attempt')->count(), 'Memiliki nilai' => $n,
            'Rata-rata (%)' => $n ? round($scores->avg(), 2) : null, 'Median (%)' => $n ? round($scores->median(), 2) : null,
            'Tertinggi (%)' => $n ? round($scores->max(), 2) : null, 'Terendah (%)' => $n ? round($scores->min(), 2) : null,
            'Ketuntasan (%)' => $n ? round(100 * $people->where('result', 'Tuntas')->count() / $n, 2) : null,
        ];
        foreach ([0, 20, 40, 60, 80] as $threshold) {
            $label = $threshold === 80 ? '80–100' : $threshold.'–<'.($threshold + 20);
            $stats['Distribusi '.$label.'%'] = $scores->filter(fn ($v) => $v >= $threshold && ($threshold === 80 || $v < $threshold + 20))->count();
        }

        return $stats;
    }

    public function analysis(Collection $people): array
    {
        $ids = $people->map(fn ($p) => $p->attempts->whereIn('status', ExamAttempt::FINISHED)->sortBy('sequence')->first()?->id)->filter()->values();
        $samples = [];
        foreach ($ids->chunk(100) as $chunk) {
            $byAttempt = $this->responses->query($chunk->all())->get()->groupBy('exam_attempt_id');
            foreach ($byAttempt as $rows) {
                $total = $rows->sum('points');
                $comparable = $rows->whereNull('points')->isEmpty() && ! $rows->contains(fn ($r) => $r->kind === 'essay');
                $shape = $rows->sortBy('version_id')->map(fn ($r) => $r->version_id.':'.$r->weight)->implode(',');
                foreach ($rows as $raw) {
                    $r = $this->responses->decode($raw);
                    $index = $r->exam_id.'|'.$r->version_id;
                    $set = $samples[$index] ?? ['exam' => $r->exam_id, 'question' => $r->question_id, 'version' => $r->version, 'kind' => $r->kind, 'n' => 0, 'blank' => 0, 'correct' => 0,
                        'partial' => 0, 'choices' => [], 'binary' => true, 'shape' => $shape, 'x' => [], 'y' => []];
                    $set['n']++;
                    $full = $r->points !== null && (float) $r->points >= (float) $r->weight;
                    if ($r->value === null) {
                        $set['blank']++;
                    }
                    if ($full) {
                        $set['correct']++;
                    }
                    if ($r->points > 0 && ! $full) {
                        $set['partial']++;
                    }
                    if (in_array($r->kind, ['multiple', 'single', 'boolean'])) {
                        foreach ($r->options as $i => $option) {
                            $letter = chr(65 + $i);
                            $set['choices'][$letter] = ($set['choices'][$letter] ?? 0) + (int) in_array($option['id'], (array) $r->value, true);
                        }
                    }
                    if (! $comparable || $set['shape'] !== $shape || $r->points < 0 || $set['partial'] || $r->kind === 'essay') {
                        $set['binary'] = false;
                    }
                    $set['x'][] = (int) $full;
                    $set['y'][] = $total - (float) $r->points;
                    $samples[$index] = $set;
                }
            }
        }
        $out = [];
        foreach ($samples as $s) {
            $pct = $s['kind'] === 'essay' ? null : round($s['correct'] * 100 / $s['n'], 2);
            $difficulty = $pct === null ? 'Manual' : ($pct < 30 ? 'Sulit' : ($pct > 70 ? 'Mudah' : 'Sedang'));
            $index = $s['binary'] && $s['n'] >= 30 ? $this->correlation($s['x'], $s['y']) : null;
            $distribution = collect($s['choices'])->map(fn ($n, $key) => $key.'='.$n)->implode(', ');
            $review = ($index !== null && $index < 0.2) || ($pct !== null && $s['n'] >= 10 && ($pct < 20 || $pct > 95));
            $out[] = ['item' => 'U'.$s['exam'].' · #'.$s['question'].' v'.$s['version'], 'n' => $s['n'], 'correct' => $pct, 'blank' => $s['blank'], 'partial' => $s['partial'],
                'choices' => $distribution ?: '—', 'difficulty' => $difficulty, 'discrimination' => $index, 'review' => $review ? 'Tinjau' : '—'];
        }

        return $out;
    }

    private function correlation(array $x, array $y): ?float
    {
        $mx = array_sum($x) / count($x);
        $my = array_sum($y) / count($y);
        $xy = $xx = $yy = 0.0;
        foreach ($x as $i => $value) {
            $a = $value - $mx;
            $b = $y[$i] - $my;
            $xx += $a * $a;
            $yy += $b * $b;
            $xy += $a * $b;
        }

        return $xx > 1e-9 && $yy > 1e-9 ? round($xy / sqrt($xx * $yy), 3) : null;
    }

    private function details(Collection $people): iterable
    {
        $attempts = $people->filter(fn ($p) => $p->stats)->keyBy(fn ($p) => $p->attempt->id);
        foreach ($attempts->keys()->chunk(100) as $chunk) {
            foreach ($this->responses->query($chunk->all())->cursor() as $raw) {
                $row = $this->responses->decode($raw);
                $p = $attempts[$row->exam_attempt_id];
                yield [$p->number, $p->name, $p->exam->title, $row->position, '#'.$row->question_id.' v'.$row->version, $row->display,
                    $row->points === null ? null : (float) $row->points, (float) $row->weight, $row->feedback];
            }
        }
    }

    public function sheets(Collection $people, bool $details): array
    {
        $summary = [];
        foreach ($this->summary($people) as $name => $value) {
            $summary[] = [$name, $value];
        }
        $summary[] = ['Dasar rekap', 'Nilai terbaik per peserta dan ujian'];
        $summary[] = ['Analisis', 'Percobaan pertama yang selesai per peserta'];
        $sheets = ['Ringkasan' => [['Indikator', 'Hasil'], $summary],
            'Daftar nilai' => [self::HEADERS, $this->rows($people), [1, 2]],
            'Analisis butir soal' => [['Butir', 'Sampel', 'Benar penuh (%)', 'Kosong', 'Parsial', 'Distribusi pilihan', 'Kesulitan', 'Daya pembeda', 'Tinjauan'], $this->analysis($people)],
            'Belum mengikuti' => [self::HEADERS, $this->rows($people->whereNull('attempt')->values()), [1, 2]],
            'Perlu remedial' => [self::HEADERS, $this->rows($people->where('result','Perlu remedial')->values()), [1, 2]],
        ];
        if ($details) {
            $sheets['Detail jawaban'] = [['NIS', 'Nama siswa', 'Ujian', 'Urutan', 'Butir', 'Jawaban', 'Poin', 'Bobot', 'Catatan'], $this->details($people), [0]];
        }

        return $sheets;
    }
}
