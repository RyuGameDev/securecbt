<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Support\Academics;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ExamBuilder
{
    public function __construct(private Blueprint $blueprint, private SecurityFloor $floor) {}

    public function assignment(User $teacher, int $id): object
    {
        abort_unless($teacher->has('guru'), 403);

        return Academics::assignments($teacher->id)->where('t.id', $id)->addSelect('c.grade_level_id')->first() ?? abort(403);
    }

    public function students(object $assignment)
    {
        return DB::table('student_enrollments as en')->join('users as u', 'u.id', '=', 'en.user_id')
            ->join('role_user as ru', 'ru.user_id', '=', 'u.id')->where('ru.role', 'siswa')
            ->where(['en.current' => 1, 'en.classroom_id' => $assignment->classroom_id, 'u.status' => 'aktif'])
            ->orderBy('u.name')->select('en.id', 'en.user_id', 'u.name', 'u.nis');
    }

    public function draft(User $teacher, array $input, ?Exam $existing = null): Exam
    {
        if ($existing) {
            Gate::forUser($teacher)->authorize('manage', $existing);
        }
        $data = Validator::make($input, [
            'title' => 'required|string|max:180', 'kind' => ['required', Rule::in(array_keys(Exam::KINDS))],
            'assignment_id' => 'required|integer', 'room_id' => 'required|integer', 'parent_id' => 'nullable|integer',
            'instructions' => 'nullable|string|max:4000', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
            'duration' => 'required|integer|min:1|max:480', 'late_minutes' => 'nullable|integer|min:1|max:1440',
            'max_attempts' => 'required|integer|min:1|max:10', 'max_score' => 'required|numeric|between:1,1000',
            'minimum_score' => 'required|numeric|between:0,1000', 'token' => 'nullable|string|min:6|max:64', 'remove_token' => 'nullable|boolean',
            'mode' => 'required|in:PRACTICE,COMPATIBILITY,STRICT', 'navigation' => 'required|in:free,sequential',
            'shuffle_questions' => 'nullable|boolean', 'shuffle_options' => 'nullable|boolean', 'allow_review' => 'nullable|boolean',
            'show_explanation' => 'nullable|boolean', 'allow_extra_time' => 'nullable|boolean',
            'proctors' => 'required|array|min:1|max:20', 'proctors.*' => 'integer|distinct',
            'participants' => 'nullable|array|max:2000', 'participants.*' => 'integer|distinct', 'subset' => 'nullable|boolean',
            'selection' => 'required|in:manual,pool', 'question_ids' => 'nullable|array|max:200', 'question_ids.*' => 'integer|distinct',
            'weights' => 'nullable|array', 'weights.*' => 'nullable|numeric|between:0.01,1000',
            'rules' => 'nullable|array|max:200', 'rules.*.topic' => 'required|string|max:120', 'rules.*.difficulty' => 'required|in:mudah,sedang,sulit',
            'rules.*.quota' => 'nullable|integer|between:0,200', 'rules.*.weight' => 'nullable|numeric|between:0.01,1000',
        ])->validate();
        $assignment = $this->assignment($teacher, (int) $data['assignment_id']);
        $this->floor->validate($data['mode']);
        if ((float) $data['minimum_score'] > (float) $data['max_score']) {
            $this->invalid('Batas ketuntasan tidak boleh melebihi nilai maksimum.');
        }
        if (! empty($data['subset']) && empty($data['participants'])) {
            $this->invalid('Pilih sekurangnya satu siswa atau gunakan seluruh kelas.');
        }
        if (! empty($data['participants']) && $this->students($assignment)->whereIn('u.id', $data['participants'])->count() !== count($data['participants'])) {
            $this->invalid('Siswa di luar kelas aktif tidak dapat ditambahkan.');
        }
        if (! empty($data['parent_id'])) {
            $parent = Exam::findOrFail($data['parent_id']);
            Gate::forUser($teacher)->authorize('manage', $parent);
            if ($parent->id === $existing?->id || $parent->teaching_assignment_id !== $assignment->id) {
                $this->invalid('Ujian asal tidak sesuai penugasan.');
            }
        }
        $this->checkRoomAndProctors((int) $data['room_id'], $data['proctors']);

        return DB::transaction(function () use ($data, $existing, $teacher, $assignment) {
            $exam = $existing ? Exam::lockForUpdate()->findOrFail($existing->id) : new Exam;
            abort_if($existing && $exam->state !== 'draft', 409, 'Hanya draf yang dapat diubah.');
            $exam->fill([
                'user_id' => $teacher->id, 'teaching_assignment_id' => $assignment->id, 'exam_room_id' => $data['room_id'],
                'parent_id' => $data['parent_id'] ?? null, 'title' => $data['title'], 'kind' => $data['kind'], 'state' => 'draft',
                'instructions' => $data['instructions'] ?? null, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
                'duration' => $data['duration'], 'late_minutes' => $data['late_minutes'] ?? null, 'max_attempts' => $data['max_attempts'],
                'max_score' => round((float) $data['max_score'], 2), 'minimum_score' => round((float) $data['minimum_score'], 2),
                'token_hash' => isset($data['token']) ? Hash::make($data['token']) : (! empty($data['remove_token']) ? null : $exam->token_hash),
                'mode' => $data['mode'], 'navigation' => $data['navigation'], 'shuffle_questions' => ! empty($data['shuffle_questions']),
                'shuffle_options' => ! empty($data['shuffle_options']), 'allow_review' => ! empty($data['allow_review']),
                'show_explanation' => ! empty($data['show_explanation']) && ! empty($data['allow_review']),
                'allow_extra_time' => ! empty($data['allow_extra_time']), 'question_count' => 0,
                'roster_filter' => ! empty($data['subset']) ? array_map('intval', $data['participants']) : null,
            ])->save();
            if ($existing) {
                foreach (['exam_questions', 'exam_sections', 'proctor_assignments'] as $table) {
                    DB::table($table)->where('exam_id', $exam->id)->delete();
                }
            }
            DB::table('proctor_assignments')->insert(array_map(fn ($id) => ['exam_id' => $exam->id, 'user_id' => $id], $data['proctors']));
            $exam->question_count = $this->blueprint->define($exam, $teacher, $assignment, $data);
            $exam->save();
            Audit::record('ujian.draf', $exam->id, ['count' => $exam->question_count, 'mode' => $exam->mode]);

            return $exam->refresh();
        }, 3);
    }

    public function schedule(User $teacher, Exam $exam): void
    {
        Gate::forUser($teacher)->authorize('manage', $exam);
        $this->floor->validate($exam->mode);
        $fingerprint = $this->fingerprint($exam->id);
        $this->blueprint->preflight($exam, $teacher);
        DB::transaction(function () use ($teacher, $exam, $fingerprint) {
            $item = Exam::lockForUpdate()->findOrFail($exam->id);
            Gate::forUser($teacher)->authorize('manage', $item);
            abort_unless($item->state === 'draft' && $fingerprint === $this->fingerprint($item->id), 409, 'Draf berubah. Periksa kembali sebelum menjadwalkan.');
            $this->floor->validate($item->mode);
            if (now()->gte($item->ends_at) || $item->starts_at->copy()->addMinutes($item->duration)->gt($item->ends_at)) {
                $this->invalid('Jadwal sudah berakhir atau jendela ujian lebih singkat daripada durasi.');
            }
            if ($item->late()) {
                $this->invalid('Batas keterlambatan untuk jadwal ini sudah lewat.');
            }
            $assignment = $this->assignment($teacher, $item->teaching_assignment_id);
            $this->checkRoomAndProctors($item->exam_room_id, DB::table('proctor_assignments')->where('exam_id', $item->id)->pluck('user_id')->all());
            $students = $this->students($assignment)->when($item->roster_filter, fn ($q, $ids) => $q->whereIn('u.id', $ids))->sharedLock()->get();
            if (! $students->count() || ($item->roster_filter && count($item->roster_filter) !== $students->count())) {
                $this->invalid('Tidak ada siswa aktif atau daftar peserta telah berubah.');
            }
            foreach ($students->chunk(200) as $chunk) {
                DB::table('exam_participants')->insert($chunk->map(fn ($row) => [
                    'exam_id' => $item->id, 'user_id' => $row->user_id, 'student_enrollment_id' => $row->id,
                    'number' => $row->nis, 'classroom' => $assignment->classroom,
                ])->values()->all());
            }
            $item->update(['state' => 'scheduled', 'published_at' => now()]);
            Audit::record('ujian.dijadwalkan', $item->id, ['count' => $students->count(), 'mode' => $item->mode]);
        }, 3);
    }

    private function fingerprint(int $id): array
    {
        return DB::table('exam_questions')->where('exam_id', $id)->orderBy('id')->pluck('id')->all();
    }

    public function end(User $teacher, Exam $exam, string $action): void
    {
        Gate::forUser($teacher)->authorize('manage', $exam);
        DB::transaction(function () use ($exam, $action) {
            $item = Exam::lockForUpdate()->findOrFail($exam->id);
            if (ExamAttempt::where(['exam_id' => $item->id, 'active' => 1])->exists()) {
                $this->invalid('Masih ada peserta yang mengerjakan ujian. Tunggu hingga semua percobaan selesai.');
            }
            if ($action === 'close' && $item->state === 'scheduled') {
                $item->update(['state' => 'closed']);
            } elseif ($action === 'archive' && in_array($item->phase(), ['closed', 'draft'])) {
                $item->update(['state' => 'archived']);
            } else {
                $this->invalid('Transisi status ujian tidak diizinkan.');
            }
            Audit::record($action === 'close' ? 'ujian.ditutup' : 'ujian.diarsipkan', $item->id);
        });
    }

    public function checkRoomAndProctors(int $room, array $ids): void
    {
        if (! DB::table('exam_rooms')->where('id', $room)->whereNull('archived_at')->sharedLock()->first(['id'])) {
            $this->invalid('Ruang ujian tidak tersedia.');
        }
        if (! $ids || Academics::people('pengawas')->whereIn('u.id', $ids)->sharedLock()->get()->count() !== count($ids)) {
            $this->invalid('Pilih pengawas yang masih aktif.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['exam' => $message]);
    }
}
