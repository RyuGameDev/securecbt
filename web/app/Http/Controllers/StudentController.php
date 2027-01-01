<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Exams\AttemptGateway;
use App\Services\Exams\ClientAccess;
use App\Services\Exams\Finalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class StudentController extends Controller
{
    public function index(Request $r, Finalizer $finalizer)
    {
        $id = $r->user()->id;
        $finalizer->due($id);
        $items = Exam::join('exam_participants as p', 'p.exam_id', '=', 'exams.id')
            ->join('student_enrollments as en', 'en.id', '=', 'p.student_enrollment_id')
            ->join('teaching_assignments as t', 't.id', '=', 'exams.teaching_assignment_id')
            ->join('subjects as m', 'm.id', '=', 't.subject_id')->join('exam_rooms as room', 'room.id', '=', 'exams.exam_room_id')
            ->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.exam_participant_id', '=', 'p.id')->where('a.active', 1))
            ->where(['p.user_id' => $id, 'en.user_id' => $id, 'en.current' => 1, 'exams.state' => 'scheduled'])
            ->where(fn ($q) => $q->where('ends_at', '>', now())->orWhereNotNull('a.id'))
            ->select('exams.*', 'p.classroom', 'm.name as subject', 'room.name as room', 'a.id as attempt_id', 'a.status as attempt_status')
            ->selectSub(DB::table('exam_attempts')->whereColumn('exam_participant_id', 'p.id')->where('status', '!=', 'INVALIDATED')->selectRaw('COUNT(*)'), 'used')
            ->orderBy('starts_at')->paginate(20);

        return view('student.index', compact('items'));
    }

    public function detail(Request $r, Exam $exam, Finalizer $finalizer)
    {
        Gate::authorize('participate', $exam);
        $id = $r->user()->id;
        $finalizer->due($id);
        $participant = DB::table('exam_participants')->where(['exam_id' => $exam->id, 'user_id' => $id])->firstOrFail();
        $attempts = ExamAttempt::where('exam_participant_id', $participant->id)->where('status', '!=', 'INVALIDATED')->get();
        $active = $attempts->firstWhere('active', 1);
        $room = DB::table('exam_rooms')->where('id', $exam->exam_room_id)->value('name');
        $canStart = $exam->phase() === 'open' && ! $exam->late() && $attempts->count() < $exam->max_attempts;
        $sameSession = $active && hash_equals($active->binding, app(ClientAccess::class)->binding($r));
        $sebFiles = app(SebController::class)->files($exam);
        $sebPage = is_string($r->query('seb')) && Str::isUuid($r->query('seb')) ? $r->query('seb') : null;

        return view('student.detail', compact('sebFiles', 'sebPage', 'sameSession', 'exam', 'participant', 'attempts', 'active', 'room', 'canStart'));
    }

    public function start(Request $r, Exam $exam, AttemptGateway $gateway)
    {
        $r->validate(['token' => 'nullable|string|max:64', 'rules' => 'accepted']);
        $attempt = $gateway->start($r, $exam);

        return $r->expectsJson() ? response()->json(['url' => route('attempt.shell',$attempt->id), 'attempt' => $attempt->id, 'now' => now()->timestamp]) : redirect()->route('attempt.shell',$attempt->id);
    }
}
