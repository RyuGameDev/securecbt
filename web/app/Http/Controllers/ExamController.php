<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\QuestionVersion;
use App\Services\Exams\Blueprint;
use App\Services\Exams\ExamBuilder;
use App\Services\Exams\SecurityFloor;
use App\Support\Academics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ExamController extends Controller
{
    public function __construct(private ExamBuilder $builder, private Blueprint $blueprint) {}

    public function index(Request $r)
    {
        $me = $r->user()->id;
        $items = Exam::where('exams.user_id', $me)->whereIn('teaching_assignment_id', DB::table('teaching_assignments')->whereNull('archived_at')->select('id'))
            ->join('teaching_assignments as t', 't.id', '=', 'teaching_assignment_id')->join('classrooms as c', 'c.id', '=', 't.classroom_id')
            ->join('subjects as m', 'm.id', '=', 't.subject_id')->select('exams.*', 'c.code as classroom', 'm.name as subject')
            ->when($r->boolean('archive'), fn ($q) => $q->where('state', 'archived'), fn ($q) => $q->where('state', '!=', 'archived'))
            ->orderByDesc('starts_at')->paginate(25)->withQueryString();

        return view('exams.index', compact('items'));
    }

    public function form(Request $r, SecurityFloor $floor, ?Exam $exam = null)
    {
        $teacher = $r->user();
        $source = $exam;
        if ($exam) {
            Gate::authorize('manage', $exam);
            abort_unless($exam->state === 'draft', 409);
        } elseif ($r->filled('source')) {
            $source = Exam::findOrFail($r->integer('source'));
            Gate::authorize('manage', $source);
        }
        $assignments = Academics::assignments($teacher->id)->get()->mapWithKeys(fn ($a) => [$a->id => $a->classroom.' · '.$a->subject.' · '.$a->semester.' '.$a->year]);
        $selected = $r->integer('assignment') ?: ($source?->teaching_assignment_id ?? $assignments->keys()->first());
        $assignment = $selected ? $this->builder->assignment($teacher, $selected) : null;
        $bank = $assignment ? $this->blueprint->bank($teacher, $assignment) : collect();
        $students = $assignment ? $this->builder->students($assignment)->get() : collect();
        $rooms = DB::table('exam_rooms')->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
        $proctors = Academics::people('pengawas')->get();
        $groups = $bank->groupBy(fn ($q) => $q->topic.'|'.$q->difficulty);
        $chosen = $rules = $supervisors = [];
        $subset = null;
        $variant = $r->validate(['variant' => 'nullable|in:remedial,susulan'])['variant'] ?? null;
        if ($source && $selected === $source->teaching_assignment_id) {
            $supervisors = DB::table('proctor_assignments')->where('exam_id', $source->id)->pluck('user_id')->all();
            $sections = DB::table('exam_sections')->where('exam_id', $source->id)->get();
            if ($sections->first()?->topic !== null) {
                $rules = $sections->keyBy(fn ($s) => $s->topic.'|'.$s->difficulty)->all();
            } else {
                $chosen = DB::table('exam_questions as eq')->join('question_versions as v', 'v.id', '=', 'eq.question_version_id')
                    ->where('eq.exam_id', $source->id)->pluck('eq.weight', 'v.question_id')->all();
            }
            $subset = $source->roster_filter;
            if (! $exam && $variant) {
                $attended = DB::table('exam_attempts')->where('exam_id', $source->id)->where('status', '!=', 'INVALIDATED');
                $subset = $variant === 'susulan' ? DB::table('exam_participants')->where('exam_id', $source->id)
                    ->whereNotIn('user_id', $attended->select('user_id'))->pluck('user_id')->all()
                    : $attended->whereNotNull('score')->groupBy('user_id')->havingRaw('MAX(score) < ?', [$source->minimum_score])->pluck('user_id')->all();
            }
        }
        $modes = $floor->choices();

        return view('exams.form', compact('exam', 'source', 'variant', 'subset', 'assignments', 'selected', 'assignment', 'bank', 'students',
            'rooms', 'proctors', 'groups', 'chosen', 'rules', 'supervisors', 'modes'));
    }

    public function save(Request $r, ?Exam $exam = null)
    {
        $item = $this->builder->draft($r->user(), $r->all(), $exam);

        return redirect()->route('exams.show', $item)->with('success', 'Draf tersimpan. Periksa pratinjau dan daftar peserta sebelum menjadwalkan.');
    }

    public function change(Request $r, Exam $exam)
    {
        $action = $r->validate(['action' => 'required|in:schedule,close,archive'])['action'];
        if ($action === 'schedule') {
            $this->builder->schedule($r->user(), $exam);
        } else {
            $this->builder->end($r->user(), $exam, $action);
        }

        return back()->with('success', 'Status ujian berhasil diperbarui.');
    }

    public function show(Request $r, Exam $exam)
    {
        Gate::authorize('manage', $exam);
        $assignment = Academics::assignments($r->user()->id, false)->where('t.id', $exam->teaching_assignment_id)->addSelect('c.grade_level_id')->firstOrFail();
        $room = DB::table('exam_rooms')->where('id', $exam->exam_room_id)->value('name');
        $proctors = DB::table('users')->whereIn('id', DB::table('proctor_assignments')->where('exam_id', $exam->id)->select('user_id'))->pluck('name');
        $sections = DB::table('exam_sections as s')->where('s.exam_id', $exam->id)
            ->select('s.*')->selectSub(DB::table('exam_questions')->selectRaw('COUNT(*)')->whereColumn('exam_section_id', 's.id'), 'pool')->get();
        $students = $exam->state === 'draft' ? $this->builder->students($assignment)->when($exam->roster_filter, fn ($q, $ids) => $q->whereIn('u.id', $ids))->get() :
            DB::table('exam_participants as p')->join('users as u', 'p.user_id', '=', 'u.id')
                ->leftJoin('exam_attempts as a', 'a.id', '=', DB::raw('(select max(sub.id) from exam_attempts sub where sub.exam_participant_id=p.id)'))
                ->where('p.exam_id', $exam->id)->orderBy('u.name')->get(['u.name', 'u.nis', 'a.status', 'a.answered', 'a.last_seen_at']);

        return view('exams.show', compact('exam', 'assignment', 'room', 'proctors', 'sections', 'students'));
    }

    public function preview(Request $r, Exam $exam)
    {
        Gate::authorize('manage', $exam);
        $name = 'preview.'.$exam->id;
        $draw = $r->session()->get($name);
        if (! $draw || $r->boolean('redraw') || count($draw) !== $exam->question_count) {
            $draw = $this->blueprint->draw($exam);
            $r->session()->put($name, $draw);
        }
        $position = max(1, min(count($draw), $r->integer('position', 1)));
        $row = $draw[$position - 1];
        abort_unless(DB::table('exam_questions')->where(['exam_id' => $exam->id, 'question_version_id' => $row['question_version_id']])->exists(), 409, 'Draf telah berubah. Buat ulang pratinjau.');
        $version = QuestionVersion::findOrFail($row['question_version_id']);
        $options = collect($version->options)->keyBy('id');
        $ordered = collect(json_decode($row['option_order'],true))->map(fn ($id) => $options[$id]);

        return view('exams.preview',compact('exam','row','version','ordered','position'));
    }
}
