<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Models\QuestionVersion;
use App\Services\Media\MediaStore;
use App\Services\Questions\QuestionBank;
use App\Services\Questions\RichText;
use App\Support\Academics;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

final class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:120', 'kind' => 'nullable|string|max:16', 'state' => 'nullable|in:draft,ready,archived',
            'difficulty' => 'nullable|in:mudah,sedang,sulit', 'subject' => 'nullable|integer', 'scope' => 'nullable|in:mine,shared', 'assignment' => 'nullable|integer']);
        $me = $request->user()->id;
        $assignments = Academics::assignments($me)->addSelect('c.grade_level_id')->get();
        $filter = isset($f['assignment']) ? ($assignments->firstWhere('id', (int) $f['assignment']) ?? abort(403)) : null;
        $items = Question::availableTo($request->user())->with('current')
            ->join('question_versions as v', fn ($j) => $j->on('v.question_id', '=', 'questions.id')->on('v.version', '=', 'questions.version'))
            ->join('users as u', 'questions.user_id', '=', 'u.id')->join('subjects as m', 'm.id', '=', 'questions.subject_id')
            ->join('grade_levels as l', 'l.id', '=', 'questions.grade_level_id')->join('semesters as s', 's.id', '=', 'questions.semester_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->when($f['q'] ?? null, fn ($q, $text) => $q->where(fn ($s) => $s->where('questions.topic', 'like', "%$text%")->orWhere('v.body', 'like', "%$text%")
                ->orWhere('questions.tags', 'like', "%$text%")->orWhere('questions.competency', 'like', "%$text%")->orWhere('u.name', 'like', "%$text%")))
            ->when($f['kind'] ?? null, fn ($q, $value) => $q->where('v.kind', $value))
            ->when($f['state'] ?? null, fn ($q, $value) => $q->where('questions.state', $value), fn ($q) => $q->where('questions.state', '!=', 'archived'))
            ->when($f['scope'] ?? null, fn ($q, $scope) => $q->where('questions.user_id', $scope === 'mine' ? '=' : '!=', $me))
            ->when($f['difficulty'] ?? null, fn ($q, $value) => $q->where('questions.difficulty', $value))
            ->when($f['subject'] ?? null, fn ($q, $value) => $q->where('questions.subject_id', $value))
            ->when($filter, fn ($q) => $q->where('questions.subject_id', $filter->subject_id)->where('questions.grade_level_id', $filter->grade_level_id)->where('questions.semester_id', $filter->semester_id))
            ->select('questions.*', 'u.name as author', 'm.name as subject', 'l.name as level', 's.name as semester', 'y.name as year')
            ->orderByDesc('questions.updated_at')->orderByDesc('questions.id')->paginate(20)->withQueryString();

        return view('questions.index', ['items' => $items, 'assignments' => $assignments, 'types' => QuestionBank::TYPES]);
    }

    public function form(Request $r, ?Question $question = null)
    {
        if ($question) {
            Gate::authorize('update', $question);
        }
        $assignments = Academics::assignments($r->user()->id)->addSelect('c.grade_level_id')
            ->when($question, fn ($q) => $q->where('t.subject_id', $question->subject_id)->where('c.grade_level_id', $question->grade_level_id))->get();
        $colleagues = Academics::assignments()->where('t.user_id', '!=', $r->user()->id)->whereIn('t.subject_id', $assignments->pluck('subject_id'))
            ->get()->unique('user_id');
        $shares = $question ? DB::table('question_shares')->where('question_id', $question->id)->pluck('user_id')->all() : [];

        return view('questions.form', ['item' => $question, 'version' => $question?->current, 'assignments' => $assignments,
            'colleagues' => $colleagues, 'shares' => $shares, 'types' => QuestionBank::TYPES]);
    }

    public function save(Request $r, QuestionBank $bank, ?Question $question = null)
    {
        $item = $bank->save($r->user(), $r->all(), $question);

        return redirect()->route('questions.show', $item)->with('success', 'Soal versi '.$item->version.' tersimpan.');
    }

    public function show(Question $question, Request $r)
    {
        Gate::authorize('view', $question);
        $versions = DB::table('question_versions')->where('question_id', $question->id)->orderByDesc('version')->get(['id', 'version', 'created_at']);
        $version = $question->current;
        if ($r->has('version')) {
            $version = QuestionVersion::where('question_id', $question->id)->where('version', $r->integer('version'))->firstOrFail();
        }
        $usage = Schema::hasTable('exam_questions') ? DB::table('exam_questions as eq')->join('exams as e', 'eq.exam_id', '=', 'e.id')
            ->join('question_versions as qv', 'qv.id', '=', 'eq.question_version_id')->where('qv.question_id', $question->id)
            ->where('e.user_id', $r->user()->id)->get(['e.title', 'qv.version', 'e.starts_at']) : collect();

        return view('questions.show', compact('question', 'versions', 'version', 'usage'));
    }

    public function copy(Request $r, Question $question, QuestionBank $bank)
    {
        return redirect()->route('questions.edit', $bank->duplicate($r->user(), $question))->with('success', 'Salinan disimpan sebagai draf pribadi.');
    }

    public function archive(Request $r)
    {
        $data = $r->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer|distinct']);
        DB::transaction(function () use ($r, $data) {
            $query = Question::availableTo($r->user())->where('questions.user_id', $r->user()->id)->whereIn('questions.id', $data['ids']);
            abort_unless((clone $query)->lockForUpdate()->get()->count() === count($data['ids']), 403);
            $query->update(['state' => 'archived']);
            foreach ($data['ids'] as $id) {
                Audit::record('soal.arsip', $id);
            }
        });

        return back()->with('success', 'Soal telah diarsipkan. Versi terdahulu tetap tersedia untuk ujian yang menggunakannya.');
    }

    public function upload(Request $r, MediaStore $store)
    {
        $r->validate(['file' => 'required|file|max:'.(config('media.limit') * 1024)]);
        abort_unless(Academics::assignments($r->user()->id)->exists(), 403);
        $media = $store->upload($r->user(), $r->file('file'));

        return response()->json(['url' => '/media/'.$media->id, 'width' => $media->width, 'height' => $media->height],201);
    }

    public function media(Request $r,string $id,MediaStore $store)
    {
        return $store->response(RichText::readable($r->user())->where('f.id',$id)->first() ?? abort(404));
    }
}
