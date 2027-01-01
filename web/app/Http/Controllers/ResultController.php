<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Exams\Finalizer;
use App\Services\Grading\Responses;
use App\Services\Media\MediaStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResultController extends Controller
{
    public function index(Request $r, Finalizer $finalizer)
    {
        $finalizer->due($r->user()->id);
        $items = DB::table('exam_attempts as a')->join('exams as e', 'a.exam_id', '=', 'e.id')->where('a.user_id', $r->user()->id)
            ->whereIn('a.status', ExamAttempt::FINISHED)->orderByDesc('a.submitted_at')
            ->select('a.id', 'a.submitted_at', 'a.status', 'a.sequence', 'a.grade_status', 'e.title', 'e.minimum_score', 'e.max_score', 'e.allow_review')
            ->selectRaw("IF(a.grade_status='published',a.score,NULL) as score")->paginate(20);

        return view('student.results', compact('items'));
    }

    private function check(int $id): ExamAttempt
    {
        $attempt = ExamAttempt::where(['id' => $id, 'user_id' => auth()->id(), 'grade_status' => 'published'])
            ->whereIn('status', ExamAttempt::FINISHED)->firstOrFail();
        abort_unless($attempt->policy['allow_review'] && in_array(Exam::findOrFail($attempt->exam_id)->phase(), ['closed', 'archived']), 403);

        return $attempt;
    }

    public function review(int $attempt, Responses $responses)
    {
        $attempt = $this->check($attempt);
        $exam = Exam::findOrFail($attempt->exam_id);
        $query = $responses->query([$attempt->id]);
        if ($attempt->policy['show_explanation']) {
            $query->addSelect('v.explanation');
        }
        $items = $query->get()->map(function ($row) use ($responses, $attempt) {
            $row = $responses->decode($row);
            $prefix = route('student.result', $attempt->id).'/gambar/';
            $row->body = str_replace('src="/media/', 'src="'.$prefix, $row->body);
            $row->explanation = str_replace('src="/media/', 'src="'.$prefix, $row->explanation ?? '');
            foreach ($row->options as &$option) {
                $option['html'] = str_replace('src="/media/', 'src="'.$prefix, $option['html']);
            }
            unset($option);

            return $row;
        });

        return view('student.review', compact('attempt', 'exam', 'items'));
    }

    public function media(int $attempt, string $id, MediaStore $store)
    {
        $a = $this->check($attempt);
        $query = DB::table('attempt_questions as q')->join('question_versions as v', 'v.id', '=', 'q.question_version_id')
            ->join('question_media as m', 'm.question_version_id', '=', 'v.id')
            ->where(['q.exam_attempt_id' => $a->id, 'm.media_file_id' => $id]);
        $allowed = $query->get(['v.body', 'v.options', 'v.prompts', 'v.explanation'])->contains(fn ($row) => str_contains($row->body.$row->options.$row->prompts.($a->policy['show_explanation'] ? $row->explanation : ''), $id));
        abort_unless($allowed, 404);

        return $store->response(DB::table('media_files')->where('id',$id)->first() ?? abort(404));
    }
}
