<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\SebProfile;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AttemptGateway
{
    public function __construct(private Blueprint $blueprint, private ClientAccess $clients, private Finalizer $finalizer) {}

    public function start(Request $request, Exam $exam): ExamAttempt
    {
        $student = $request->user();
        Gate::forUser($student)->authorize('participate', $exam);
        $this->finalizer->due($student->id);

        return DB::transaction(function () use ($student, $exam, $request) {
            $user = User::lockForUpdate()->findOrFail($student->id);
            abort_unless($user->has('siswa') && $user->auth_version === $student->auth_version, 403);
            $item = Exam::sharedLock()->findOrFail($exam->id);
            $participant = DB::table('exam_participants')->where(['exam_id' => $item->id, 'user_id' => $student->id])->lockForUpdate()->first() ?? abort(403);
            // Kunci users di atas mengurutkan pembuatan percobaan milik siswa ini.
            // FOR UPDATE atas entri indeks yang belum ada dapat mengunci rentang siswa lain.
            $activeId = ExamAttempt::where(['user_id' => $user->id, 'active' => 1])->value('id');
            if ($activeId !== null) {
                $active = ExamAttempt::whereKey($activeId)->lockForUpdate()->first();
                abort_unless($active && $active->active && $active->user_id === $user->id, 409, 'Status pengerjaan berubah. Perbarui jadwal ujian.');
                abort_unless($active->exam_id === $item->id, 409, 'Masih ada ujian lain yang berlangsung.');
                $this->clients->verify($request, $active);

                return $active;
            }
            abort_unless($item->phase() === 'open' && ! $item->late(), 403, 'Di luar jadwal mulai ujian.');
            $past = ExamAttempt::where('exam_participant_id', $participant->id)->get(['sequence', 'status']);
            abort_if($past->where('status', '!=', 'INVALIDATED')->count() >= $item->max_attempts, 409, 'Kesempatan ujian telah habis.');
            Gate::forUser($user)->authorize('participate', $item);
            $client = $this->clients->start($request, $item);
            if ($item->token_hash && (! is_string($request->token) || ! Hash::check($request->token, $item->token_hash))) {
                throw ValidationException::withMessages(['token' => 'Token masuk tidak sesuai. Minta token terbaru kepada pengawas.']);
            }
            $draw = $this->blueprint->draw($item);
            $start = now()->startOfSecond();
            abort_if($start->gte($item->ends_at), 403, 'Jadwal telah berakhir.');
            $policy = ['mode' => $item->mode, 'rules' => app(SecurityFloor::class)->rules(), 'navigation' => $item->navigation, 'heartbeat' => config('exam.heartbeat'),
                'allow_review' => $item->allow_review, 'show_explanation' => $item->show_explanation,
                'max_score' => $item->max_score, 'minimum_score' => $item->minimum_score, 'question_count' => $item->question_count,
                'shuffle_questions' => $item->shuffle_questions, 'shuffle_options' => $item->shuffle_options];
            $attempt = ExamAttempt::create($client + [
                'exam_participant_id' => $participant->id, 'exam_id' => $item->id, 'user_id' => $user->id,
                'sequence' => ($past->max('sequence') ?? 0) + 1, 'status' => 'IN_PROGRESS', 'active' => 1, 'policy' => $policy,
                'started_at' => $start, 'last_seen_at' => $start, 'deadline' => $start->copy()->addMinutes($item->duration)->min($item->ends_at),
            ]);
            $this->clients->bind($attempt);
            DB::table('attempt_questions')->insert(array_map(fn ($row) => $row + ['exam_attempt_id' => $attempt->id], $draw));
            DB::table('exam_participants')->where('id', $participant->id)->whereNull('attendance_at')->update(['attendance_at' => $start]);
            Audit::record('ujian.dimulai', $attempt->id, ['exam' => $exam->id, 'client' => $attempt->client, 'mode' => $item->mode]);

            return $attempt->refresh();
        }, 3);
    }

    /** Semua aksi siswa dimulai di sini. Finalisasi tenggat harus di-commit sebelum respons penolakan dikirim. */
    public function run(Request $request, int $id, string $action, callable $operation)
    {
        $user = $request->user();
        abort_unless($user->has('siswa'), 403);

        return DB::transaction(function () use ($request, $user, $id, $action, $operation) {
            $attempt = ExamAttempt::where(['id' => $id, 'user_id' => $user->id])->lockForUpdate()->firstOrFail();
            $this->clients->verify($request, $attempt, $action);
            if (in_array($attempt->status, ExamAttempt::RUNNING, true) && now()->gte($attempt->deadline)) {
                $this->finalizer->finish($attempt, true);
            }
            if (in_array($attempt->status, ExamAttempt::FINISHED, true)) {
                return response()->json($this->clock($attempt) + ['receipt' => $attempt->submitted_at->toDateTimeString()], $action === 'submit' ? 200 : 410);
            }
            abort_if($attempt->status === 'INVALIDATED', 403, 'Percobaan sudah dibatalkan.');
            $enrolled = DB::table('exam_participants as p')->join('student_enrollments as en', 'en.id', '=', 'p.student_enrollment_id')
                ->join('exams as e', 'e.id', '=', 'p.exam_id')->where(['p.id' => $attempt->exam_participant_id, 'p.user_id' => $user->id,
                    'p.exam_id' => $attempt->exam_id, 'en.user_id' => $user->id, 'en.current' => 1, 'e.state' => 'scheduled'])
                ->where('e.starts_at', '<=', now())->exists();
            abort_unless($enrolled && $attempt->active, 403, 'Kepesertaan sudah tidak aktif.');
            if ($attempt->status === 'LOCKED' && ! in_array($action, ['unlock', 'heartbeat', 'event', 'shell'], true)) {
                return response()->json($this->clock($attempt) + ['message' => 'Ujian terkunci. Hubungi pengawas.'], 423);
            }

            return $operation($attempt);
        }, 3);
    }

    public function clock(ExamAttempt $attempt): array
    {
        $quit = null;
        if ($attempt->client === 'seb' && in_array($attempt->status, ExamAttempt::FINISHED, true)) {
            $profile = DB::table('client_sessions')->where('id', $attempt->client_session_id)->value('seb_profile_id');
            $item = SebProfile::find($profile);
            if ($item) {
                $quit = route('seb.quit',$item->quit_key);
            }
        }

        return ['quit' => $quit, 'generation' => $attempt->lock_generation, 'status' => $attempt->status, 'now' => now()->getTimestamp(), 'deadline' => $attempt->deadline->getTimestamp(), 'position' => $attempt->position];
    }
}
