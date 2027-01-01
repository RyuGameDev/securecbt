<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Exams\Finalizer;
use App\Services\Grading\Gradebook;
use App\Services\Grading\Report;
use App\Services\Grading\Responses;
use App\Support\Academics;
use App\Support\Audit;
use App\Support\Printable;
use App\Support\Workbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class GradesController extends Controller
{
    public function __construct(private Gradebook $grades, private Report $report, private Finalizer $finalizer) {}

    private function filters(Request $r): array
    {
        return $r->validate(['exam' => 'nullable|integer', 'classroom' => 'nullable|integer', 'subject' => 'nullable|integer',
            'year' => 'nullable|integer', 'semester' => 'nullable|in:Ganjil,Genap', 'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d', 'result' => 'nullable|in:pass,fail,pending,absent', 'details' => 'nullable|boolean']);
    }

    public function index(Request $r)
    {
        $filters = $this->filters($r);
        $assignments = Academics::assignments($r->user()->id, false)->whereNull('t.archived_at')->get();
        $items = $this->report->exams($r->user(), $filters)
            ->selectSub(DB::table('exam_participants')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id'), 'participants')
            ->selectSub(DB::table('exam_attempts')->selectRaw('COUNT(DISTINCT user_id)')->whereColumn('exam_id', 'exams.id')->whereIn('status', ExamAttempt::FINISHED), 'finished')
            ->selectSub(DB::table('exam_attempts')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id')->where('grade_status', 'pending'), 'pending')
            ->paginate(25)->withQueryString();

        return view('grades.index', compact('items', 'assignments', 'filters'));
    }

    public function show(Request $r, Exam $exam)
    {
        Gate::authorize('manage', $exam);
        $this->finalizer->due(examId: $exam->id);
        $filters = ['exam' => $exam->id] + $this->filters($r);
        $item = $this->report->exams($r->user(), $filters)->firstOrFail();
        $people = $this->report->roster(collect([$item]), $filters['result'] ?? null);
        $stats = $this->report->summary($people);
        $analysis = $this->report->analysis($people);

        return view('grades.show', ['exam' => $item, 'people' => $people, 'stats' => $stats, 'analysis' => $analysis, 'filters' => $filters]);
    }

    public function review(Exam $exam, int $attempt, Responses $responses)
    {
        Gate::authorize('manage', $exam);
        $attempt = ExamAttempt::where(['id' => $attempt, 'exam_id' => $exam->id])->whereIn('status', ExamAttempt::FINISHED)->firstOrFail();
        $student = DB::table('users')->where('id', $attempt->user_id)->first(['name', 'nis']);
        $items = $responses->forTeacher($attempt);
        $changes = DB::table('grade_revisions as r')->join('users as u', 'r.user_id', '=', 'u.id')
            ->where('r.exam_attempt_id', $attempt->id)->orderByDesc('r.id')->get(['u.name', 'r.*']);
        Audit::record('nilai.tinjauan', $attempt->id);

        return view('grades.review', compact('exam', 'attempt', 'student', 'items', 'changes'));
    }

    public function score(Request $r, Exam $exam, int $attempt)
    {
        Gate::authorize('manage', $exam);
        $data = $r->validate(['item' => 'required|integer', 'revision' => 'required|integer', 'score' => 'required|numeric|min:0',
            'feedback' => 'nullable|string|max:4000', 'reason' => 'required|string|min:5|max:500']);
        $this->grades->manual($r->user(), $exam, $attempt, $data);

        return back()->with('success', 'Poin esai disimpan. Nilai harus dipublikasikan setelah koreksi selesai.');
    }

    public function regrade(Request $r, Exam $exam, int $attempt)
    {
        Gate::authorize('manage', $exam);
        $data = $r->validate(['revision' => 'required|integer', 'reason' => 'required|string|min:5|max:500']);
        $this->grades->regrade($r->user(), $exam, $attempt, (int) $data['revision'], $data['reason']);

        return back()->with('success', 'Nilai objektif dihitung ulang berdasarkan versi soal saat ujian. Publikasikan lagi setelah ditinjau.');
    }

    public function publish(Request $r, Exam $exam)
    {
        Gate::authorize('manage', $exam);
        $r->validate(['publish' => 'required|boolean']);
        $this->finalizer->due(examId: $exam->id);
        $count = $this->grades->publish($r->user(), $exam, $r->boolean('publish'));

        return back()->with('success', $count.' nilai '.($r->boolean('publish') ? 'dipublikasikan.' : 'ditahan.'));
    }

    public function export(Request $r, string $format, Workbook $book, Printable $pdf)
    {
        $filters = $this->filters($r);
        if (isset($filters['exam'])) {
            Gate::authorize('manage', Exam::findOrFail($filters['exam']));
        }
        $exams = $this->report->exams($r->user(), $filters)->get();
        abort_if($exams->isEmpty(), 404, 'Tidak ada ujian yang sesuai.');
        foreach ($exams as $exam) {
            $this->finalizer->due(examId: $exam->id);
        }
        $people = $this->report->roster($exams, $filters['result'] ?? null);
        $title = $exams->count() === 1 ? $exams->first()->title.' · '.$exams->first()->classroom : 'Rekap '.$exams->count().' ujian';
        $details = $r->boolean('details') && $format === 'xlsx';
        Audit::record($details ? 'nilai.ekspor_detail' : 'nilai.ekspor', $filters['exam'] ?? null, ['count' => $people->count(), 'format' => $format]);
        if ($format === 'csv') {
            return $book->csv('nilai', Report::HEADERS, $this->report->rows($people));
        }
        if ($format === 'pdf') {
            $rows = $people->map(fn ($p) => [$p->number, $p->name, $p->classroom, $p->exam->subject, $p->exam->title, $p->score, $p->exam->max_score, $p->result]);

            return $pdf->report('nilai', $title, ['NIS', 'Nama siswa', 'Kelas', 'Pelajaran', 'Ujian', 'Nilai', 'Maks.', 'Ketuntasan'], $rows,
                array_slice($this->report->summary($people),0,10), 'Satu baris per peserta dan ujian menggunakan nilai terbaik. Statistik memakai skala persentase. Nilai yang belum selesai dikoreksi dikecualikan.');
        }

        return $book->export('nilai',$this->report->sheets($people,$details),$title);
    }
}
